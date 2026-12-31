<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\FinanceiroLancamento;
use App\Models\PrestacaoContas;
use App\Models\User;
use App\Services\Financeiro\LancamentoService;
use Database\Seeders\RoleSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PrestacaoContasTest extends TestCase
{
    use RefreshDatabase;

    private User $tesoureiro;
    private User $c1;
    private User $c2;
    private User $c3;
    private User $pcf; // presidente do Conselho Fiscal
    private User $presidente; // Presidente Executivo (assina o balancete com o tesoureiro)

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Role::firstOrCreate(['name' => 'conselho_fiscal']);

        $this->tesoureiro = User::factory()->create(['name' => 'Tesoureiro', 'password' => 'senha-tesouraria']);
        $this->tesoureiro->assignRole('financeiro');

        $this->presidente = User::factory()->create(['name' => 'Presidente Executivo', 'password' => 'senha-pres']);
        $this->presidente->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $this->presidente->assignRole('presidente');

        // Estatuto, art. 41: 4 membros efetivos (presidente, secretário e dois efetivos)
        foreach (['c1' => ['Conselheiro Um', 'secretario'], 'c2' => ['Conselheiro Dois', 'efetivo'], 'c3' => ['Conselheiro Três', 'efetivo'], 'pcf' => ['Presidente do Conselho', 'presidente']] as $prop => [$nome, $cargo]) {
            $this->{$prop} = User::factory()->create(['name' => $nome, 'password' => 'senha-conselho']);
            $this->{$prop}->assignRole('conselho_fiscal');
            $this->{$prop}->forceFill(['conselho_cargo' => $cargo])->save();
        }

        // Novembro/2026: saldo anterior 1.000, entram 500, saem 200
        $this->lancar('receita', 1000, '2026-10-15', 'Saldo anterior');
        $this->lancar('receita', 500, '2026-11-10', 'Mensalidade');
        $this->lancar('despesa', 150, '2026-11-12', 'Energia');
        $this->lancar('despesa', 50, '2026-11-20', 'Material de escritório');
    }

    private function lancar(string $tipo, float $valor, string $data, string $categoria): FinanceiroLancamento
    {
        return FinanceiroLancamento::create([
            'tipo' => $tipo, 'valor' => $valor, 'data_lancamento' => $data, 'data_pagamento' => $data,
            'situacao' => 'pago', 'repeticao' => 'unica', 'categoria_nome' => $categoria, 'descricao' => $categoria,
        ]);
    }

    private function preparar(): PrestacaoContas
    {
        $this->actingAs($this->tesoureiro)->post('/prestacoes', ['competencia' => '2026-11', 'nota_tesouraria' => 'Mês normal'])
            ->assertRedirect();

        return PrestacaoContas::firstOrFail();
    }

    /** Estatuto, art. 34, "q": Diretor Financeiro e Presidente Executivo assinam juntos */
    private function enviar(PrestacaoContas $p): void
    {
        $this->actingAs($this->tesoureiro)->post("/prestacoes/{$p->id}/enviar", ['senha' => 'senha-tesouraria'])->assertSessionHas('success');
        $this->actingAs($this->presidente)->post("/prestacoes/{$p->id}/enviar", ['senha' => 'senha-pres'])->assertSessionHas('success');
    }

    private function votar(User $conselheiro, PrestacaoContas $p, string $voto, ?string $parecer = null)
    {
        return $this->actingAs($conselheiro)->post("/prestacoes/{$p->id}/votar", ['voto' => $voto, 'parecer' => $parecer, 'senha' => 'senha-conselho']);
    }

    public function test_conselho_fiscal_so_ve_a_prestacao_depois_de_concluida_e_remetida(): void
    {
        $p = $this->preparar(); // ainda em preparação pela Diretoria Financeira
        $this->actingAs($this->c1)->get('/prestacoes')->assertOk()->assertDontSee('/prestacoes/' . $p->id);
        $this->actingAs($this->c1)->get(route('prestacoes.show', $p))->assertForbidden();
        $this->actingAs($this->c1)->get(route('prestacoes.imprimir', $p))->assertForbidden();
        $this->actingAs($this->c1)->post(route('prestacoes.perguntar', $p), ['pergunta' => 'x'])->assertForbidden();
        $this->actingAs($this->c1)->get('/financeiro/lancamentos')->assertRedirect(); // área interna da Diretoria Financeira
        $this->actingAs($this->tesoureiro)->get(route('prestacoes.show', $p))->assertOk();

        $p->forceFill(['status' => PrestacaoContas::EM_ANALISE])->save(); // remetida ao Conselho
        $this->actingAs($this->c1)->get(route('prestacoes.show', $p))->assertOk();
    }

    /** 31/12/2026: "novembro" virava 31/11, que o PHP passa para dezembro */
    public function test_no_dia_31_prepara_o_mes_escolhido(): void
    {
        $this->travelTo('2026-12-31 10:00:00');

        $this->assertSame('2026-11-01', $this->preparar()->competencia->toDateString());
    }

    public function test_preparar_tira_a_fotografia_do_mes(): void
    {
        $p = $this->preparar();

        $this->assertSame('rascunho', $p->status);
        $this->assertSame('1000.00', (string) $p->saldo_inicial);
        $this->assertSame('500.00', (string) $p->receitas);
        $this->assertSame('200.00', (string) $p->despesas);
        $this->assertSame('1300.00', (string) $p->saldo_final);
        $this->assertSame(['Energia', 'Material de escritório'], array_keys($p->resumo['despesas_por_categoria']));
        $this->assertSame(64, strlen($p->hash_resumo));
    }

    public function test_fluxo_completo_aprovado(): void
    {
        $p = $this->preparar();
        $this->enviar($p);

        $p->refresh();
        $this->assertSame('em_analise', $p->status);
        $this->assertSame(3, $p->qtd_conselheiros);
        $this->assertTrue($p->assinaturasValidas()->where('papel', 'tesoureiro')->exists());

        // Mês travado no financeiro
        $energia = FinanceiroLancamento::where('categoria_nome', 'Energia')->first();
        try {
            app(LancamentoService::class)->excluir($energia);
            $this->fail('O mês enviado deveria estar travado');
        } catch (DomainException $e) {
            $this->assertStringContainsString('fechado', $e->getMessage());
        }

        // Pergunta e resposta
        $this->actingAs($this->c1)->post("/prestacoes/{$p->id}/perguntar", ['pergunta' => 'Qual a nota da energia?']);
        $esc = $p->esclarecimentos()->firstOrFail();
        $this->votar($this->c1, $p, 'aprovo')->assertSessionHas('error', fn ($m) => str_contains($m, 'sem resposta'));
        $this->actingAs($this->tesoureiro)->post("/prestacoes/esclarecimentos/{$esc->id}/responder", ['resposta' => 'Conta da COSERN, anexa.']);

        $this->votar($this->c1, $p, 'aprovo')->assertSessionHas('success');
        $this->votar($this->c2, $p, 'aprovo')->assertSessionHas('success');
        $this->assertSame('em_analise', $p->fresh()->status); // falta um voto
        $this->votar($this->c3, $p, 'aprovo_ressalvas', 'Pedir três orçamentos nas próximas compras')->assertSessionHas('success');

        $p->refresh();
        $this->assertSame('aprovada_ressalvas', $p->status);
        $this->assertNotNull($p->concluido_em);
        $this->assertSame(5, $p->assinaturasValidas()->count());
    }

    public function test_maioria_contra_reprova_e_tesouraria_reabre(): void
    {
        $p = $this->preparar();
        $this->enviar($p);

        $this->votar($this->c1, $p, 'reprovo', 'Faltam comprovantes');
        $this->votar($this->c2, $p, 'reprovo', 'Faltam comprovantes');
        $this->votar($this->c3, $p, 'aprovo');

        // 2 x 1: a maioria decide, mas o parecer precisa de 3 dos 4 efetivos (art. 41, §5º)
        $this->assertSame('em_analise', $p->fresh()->status);

        // Sem empate, o presidente do Conselho não vota contra a maioria (art. 44)
        $this->actingAs($this->pcf)->post("/prestacoes/{$p->id}/votar-presidente-conselho", ['voto' => 'aprovo', 'senha' => 'senha-conselho'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'só ratifica'));
        $this->actingAs($this->pcf)->post("/prestacoes/{$p->id}/votar-presidente-conselho", ['voto' => 'reprovo', 'parecer' => 'Ratifico', 'senha' => 'senha-conselho'])
            ->assertSessionHas('success');

        $p->refresh();
        $this->assertSame('reprovada', $p->status);
        $this->assertSame(now()->addDays(15)->toDateString(), $p->prazo_regularizacao->toDateString()); // art. 42, "c"

        $this->actingAs($this->tesoureiro)->post("/prestacoes/{$p->id}/reabrir", ['motivo' => 'Juntar comprovantes'])->assertSessionHas('success');
        $p->refresh();
        $this->assertSame('rascunho', $p->status);
        $this->assertSame(0, $p->assinaturasValidas()->count());
        $this->assertSame(6, $p->assinaturas()->whereNotNull('invalidada_em')->count()); // histórico guardado

        // Mês destravado de novo
        app(LancamentoService::class)->reabrir(FinanceiroLancamento::where('categoria_nome', 'Energia')->first());
        $this->assertSame('pendente', FinanceiroLancamento::where('categoria_nome', 'Energia')->value('situacao'));
    }

    public function test_regras_do_voto(): void
    {
        $p = $this->preparar();

        // Ainda não enviada: o Conselho nem enxerga
        $this->votar($this->c1, $p, 'aprovo')->assertForbidden();

        $this->enviar($p);

        // Senha errada não assina
        $this->actingAs($this->c1)->post("/prestacoes/{$p->id}/votar", ['voto' => 'aprovo', 'senha' => 'errada'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Senha incorreta'));

        // Ressalva sem parecer
        $this->votar($this->c1, $p, 'aprovo_ressalvas')->assertSessionHas('error', fn ($m) => str_contains($m, 'parecer'));

        // Vota uma vez só
        $this->votar($this->c1, $p, 'aprovo')->assertSessionHas('success');
        $this->votar($this->c1, $p, 'aprovo')->assertSessionHas('error', fn ($m) => str_contains($m, 'já votou'));

        // Tesoureiro não vota
        $this->actingAs($this->tesoureiro)->post("/prestacoes/{$p->id}/votar", ['voto' => 'aprovo', 'senha' => 'senha-tesouraria'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'membros efetivos'));

        // Presidente do Conselho não vota como membro (só desempata ou ratifica – art. 44)
        $this->actingAs($this->pcf)->post("/prestacoes/{$p->id}/votar", ['voto' => 'aprovo', 'senha' => 'senha-conselho'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'empate'));
    }

    public function test_mudanca_depois_do_envio_e_detectada(): void
    {
        $p = $this->preparar();
        $this->enviar($p);

        // Alguém grava um lançamento no mês já enviado por fora das telas (as telas e os pagamentos são travados)
        $this->lancar('receita', 86.3, '2026-11-25', 'Mensalidade');

        $this->actingAs($this->c1)->get("/prestacoes/{$p->id}")->assertOk()->assertSee('foram alterados depois do envio');
        $this->votar($this->c1, $p, 'aprovo')->assertSessionHas('error', fn ($m) => str_contains($m, 'alterados depois do envio'));
    }

    public function test_ajuste_em_mes_fechado_com_motivo_e_auditoria(): void
    {
        $p = $this->preparar();
        $this->enviar($p);
        $this->votar($this->c1, $p, 'aprovo');

        $energia = FinanceiroLancamento::where('categoria_nome', 'Energia')->first();

        // Moderador/admin não liberam; conselheiro também não
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        // o admin técnico nem entra na prestação de contas (níveis de acesso, 25/12/2026)
        $this->actingAs($admin)->post("/prestacoes/{$p->id}/ajuste", ['motivo' => 'Corrigir a categoria da energia'])->assertRedirect(route('index'));
        $this->actingAs($this->tesoureiro)->post("/prestacoes/{$p->id}/ajuste", ['motivo' => 'curto'])->assertSessionHasErrors('motivo');

        // Tesoureiro libera com motivo: o mês destrava e a votação fica suspensa
        $this->actingAs($this->tesoureiro)->post("/prestacoes/{$p->id}/ajuste", ['motivo' => 'O Conselho determinou corrigir o valor da conta de energia'])
            ->assertSessionHas('success');
        $this->votar($this->c2, $p, 'aprovo')->assertSessionHas('error', fn ($m) => str_contains($m, 'ajuste'));

        $this->actingAs($this->tesoureiro);
        app(LancamentoService::class)->reabrir($energia);
        app(LancamentoService::class)->atualizar($energia->fresh(), ['valor' => 140]);
        app(LancamentoService::class)->pagar($energia->fresh(), '2026-11-12');

        // A alteração ficou na auditoria, com quem e quando
        $alteracoes = app(\App\Services\Financeiro\PrestacaoContasService::class)->alteracoesDoAjuste($p->ajusteAberto());
        $this->assertTrue($alteracoes->contains(fn ($a) => $a->user_id === $this->tesoureiro->id && ($a->depois['valor'] ?? null) == 140));

        // Encerrar com a senha: números mudaram, volta para análise com votos anteriores invalidados
        $this->actingAs($this->tesoureiro)->post("/prestacoes/{$p->id}/ajuste/encerrar", ['senha' => 'senha-tesouraria'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'segunda assinatura'));

        $p->refresh();
        $this->assertSame('aguardando_coassinatura', $p->status); // números novos: as duas assinaturas de novo
        $this->assertSame(1, $p->assinaturasValidas()->count()); // só a do tesoureiro que encerrou
        $this->actingAs($this->presidente)->post("/prestacoes/{$p->id}/enviar", ['senha' => 'senha-pres'])->assertSessionHas('success');

        $p->refresh();
        $this->assertSame('em_analise', $p->status);
        $this->assertSame(2, $p->assinaturasValidas()->count());
        $this->assertSame('190.00', (string) $p->despesas);
        $this->assertStringContainsString('corrigir o valor da conta de energia', $p->nota_tesouraria);
        $this->assertTrue(\App\Models\Auditoria::where('evento', 'ajuste_liberado')->exists());
        $this->assertTrue(\App\Models\Auditoria::where('evento', 'ajuste_encerrado')->exists());

        // Mês travado de novo
        $this->expectException(DomainException::class);
        app(LancamentoService::class)->excluir($energia->fresh());
    }

    public function test_empate_e_desempatado_pelo_presidente_do_conselho(): void
    {
        // Suplente convocado no lugar de um efetivo: 4 votantes, empate possível
        $suplente = User::factory()->create(['password' => 'senha-conselho']);
        $suplente->assignRole('conselho_fiscal');
        $suplente->forceFill(['conselho_cargo' => 'suplente_convocado'])->save();

        $p = $this->preparar();
        $this->enviar($p);
        $this->assertSame(4, $p->fresh()->qtd_conselheiros);

        $this->votar($this->c1, $p, 'aprovo');
        $this->votar($this->c2, $p, 'aprovo');
        $this->votar($this->c3, $p, 'reprovo', 'Sem comprovantes');

        // Presidente do Conselho ainda não pode desempatar: falta um voto
        $this->votar($suplente, $p, 'reprovo', 'Sem comprovantes');
        $this->assertSame('em_analise', $p->fresh()->status);

        $this->actingAs($this->pcf)->post("/prestacoes/{$p->id}/votar-presidente-conselho", ['voto' => 'aprovo_ressalvas', 'parecer' => 'Aprovo, mas juntem os comprovantes', 'senha' => 'senha-conselho'])
            ->assertSessionHas('success');

        $this->assertSame('aprovada_ressalvas', $p->fresh()->status);
    }

    public function test_suplente_nao_convocado_so_acompanha(): void
    {
        $suplente = User::factory()->create(['password' => 'senha-conselho']);
        $suplente->assignRole('conselho_fiscal');
        $suplente->forceFill(['conselho_cargo' => 'suplente'])->save();

        $p = $this->preparar();
        $this->enviar($p);

        $this->actingAs($suplente)->get("/prestacoes/{$p->id}")->assertOk()->assertDontSee('Assinar voto');
        $this->votar($suplente, $p, 'aprovo')->assertSessionHas('error');
    }

    public function test_sem_conselheiros_nao_envia(): void
    {
        // Conselheiros sem cargo definido: ninguém vota
        foreach ([$this->c1, $this->c2, $this->c3] as $c) {
            $c->forceFill(['conselho_cargo' => null])->save();
        }
        $p = $this->preparar();
        $this->actingAs($this->tesoureiro)->post("/prestacoes/{$p->id}/enviar", ['senha' => 'senha-tesouraria'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'cargo'));

        // Sem ninguém no Conselho
        foreach ([$this->c1, $this->c2, $this->c3, $this->pcf] as $c) {
            $c->removeRole('conselho_fiscal');
        }
        $this->actingAs($this->tesoureiro)->post("/prestacoes/{$p->id}/enviar", ['senha' => 'senha-tesouraria'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'conselho_fiscal'));
        $this->assertSame('rascunho', $p->fresh()->status);
    }

    public function test_presidente_da_ciencia_e_documento_pode_ser_verificado(): void
    {
        $presidente = $this->presidente;

        $p = $this->preparar();
        $this->enviar($p);
        foreach ([$this->c1, $this->c2, $this->c3] as $c) {
            $this->votar($c, $p, 'aprovo');
        }

        $this->actingAs($presidente)->post("/prestacoes/{$p->id}/ciencia", ['senha' => 'senha-pres'])->assertSessionHas('success');

        // Fase 4: dá para colher assinaturas digitais do documento, com os signatários já sugeridos
        $this->actingAs($presidente)->get("/assinaturas/novo?prestacao={$p->id}")->assertOk()
            ->assertSee('Prestação de contas – ' . $p->competenciaDescricao())->assertSee('Conselheiro Um');
        $this->assertTrue($p->assinaturasValidas()->where('papel', 'presidente_ciencia')->exists());

        $this->actingAs($this->c1)->get("/prestacoes/{$p->id}/imprimir")->assertOk()->assertSee('PRESTAÇÃO DE CONTAS')->assertSee($p->codigoVerificacao());

        $codigo = $p->assinaturas()->first()->codigo;
        auth()->logout();
        $this->get("/verificar-assinatura/{$codigo}")->assertOk()->assertSee('válida')->assertDontSee('1.300,00');
        $this->get('/verificar-assinatura/XXXX-YYYY')->assertOk()->assertSee('Nenhuma assinatura');
    }

    public function test_quem_acessa(): void
    {
        $associado = User::factory()->create();
        $associado->assignRole('associado');
        $this->actingAs($associado)->get('/prestacoes')->assertRedirect(route('index'));

        $this->actingAs($this->c1)->get('/prestacoes')->assertOk()->assertDontSee('Preparar prestação');
        $this->actingAs($this->c1)->post('/prestacoes', ['competencia' => '2026-11'])->assertForbidden();
        $this->actingAs($this->tesoureiro)->get('/prestacoes')->assertOk()->assertSee('Preparar prestação');
    }

    public function test_transparencia_mostra_so_meses_aprovados_em_percentuais(): void
    {
        $associado = User::factory()->create();
        $associado->assignRole('associado');

        $p = $this->preparar();
        $this->actingAs($associado)->get('/transparencia')->assertOk()->assertSee('Ainda não há ano com as contas aprovadas');

        $this->enviar($p);
        foreach ([$this->c1, $this->c2, $this->c3] as $c) {
            $this->votar($c, $p, 'aprovo');
        }

        // Aprovado, mas só aparece depois de liberado para divulgação (Tesoureiro pede, Presidente dá o aval)
        $this->actingAs($associado)->get('/transparencia')->assertDontSee('Energia');
        \App\Models\Financeiro\Publicacao::create(['periodicidade' => 'mensal', 'nome' => 'Novembro de 2026', 'inicio' => $p->competencia, 'fim' => $p->competencia, 'status' => 'publicada']);

        $this->actingAs($associado)->get('/transparencia?periodicidade=mensal')
            ->assertOk()
            ->assertSee('Energia')
            ->assertSee('75,0%') // 150 de 200
            ->assertSee('25,0%')
            ->assertDontSee('Material de escritório (');
    }

    public function test_relatorios_resultado_e_fluxo(): void
    {
        $this->actingAs($this->tesoureiro)->get('/financeiro/relatorios/resultado?de=2026-11-01&ate=2026-11-30')
            ->assertOk()->assertSee('Energia')->assertSee('75,0%');

        $fluxo = app(\App\Services\Financeiro\RelatorioFinanceiroService::class)->fluxoDeCaixa(2026);
        $this->assertSame(500.0, $fluxo[10]['receita_realizada']);
        $this->assertSame(200.0, $fluxo[10]['despesa_realizada']);
        $this->assertSame(1300.0, $fluxo[10]['acumulado_realizado']);

        $this->actingAs($this->tesoureiro)->get('/financeiro/relatorios/fluxo-de-caixa?ano=2026')->assertOk()->assertSee('Novembro');
    }

    public function test_balancete_exige_assinatura_conjunta_do_presidente_e_do_tesoureiro(): void
    {
        $p = $this->preparar();

        // Conselheiro não assina a apresentação
        $this->actingAs($this->c1)->post("/prestacoes/{$p->id}/enviar", ['senha' => 'senha-conselho'])->assertForbidden();

        // Primeira assinatura (presidente) trava o mês, mas não envia
        $this->actingAs($this->presidente)->post("/prestacoes/{$p->id}/enviar", ['senha' => 'senha-pres'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Diretor Financeiro'));
        $p->refresh();
        $this->assertSame('aguardando_coassinatura', $p->status);
        $this->assertTrue(app(\App\Services\Financeiro\PrestacaoContasService::class)->mesTravado('2026-11-10'));

        // A mesma pessoa não assina duas vezes
        $this->actingAs($this->presidente)->post("/prestacoes/{$p->id}/enviar", ['senha' => 'senha-pres'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'outra pessoa'));

        // Conselheiros ainda não votam (nem enxergam: falta a segunda assinatura da Diretoria)
        $this->votar($this->c1, $p, 'aprovo')->assertForbidden();

        // Segunda assinatura (tesoureiro) envia ao Conselho
        $this->actingAs($this->tesoureiro)->post("/prestacoes/{$p->id}/enviar", ['senha' => 'senha-tesouraria'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'enviada ao Conselho'));
        $p->refresh();
        $this->assertSame('em_analise', $p->status);
        $this->assertEqualsCanonicalizing(['presidente', 'tesoureiro'], $p->assinaturasValidas()->pluck('papel')->all());
    }

    public function test_sem_presidente_executivo_nao_comeca_a_assinar(): void
    {
        $this->presidente->removeRole('presidente');
        $p = $this->preparar();

        $this->actingAs($this->tesoureiro)->post("/prestacoes/{$p->id}/enviar", ['senha' => 'senha-tesouraria'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Presidente Executivo'));
        $this->assertSame('rascunho', $p->fresh()->status);
    }

    public function test_presidente_do_conselho_deliberativo_acumula_com_presidente_executivo(): void
    {
        // Hoje a mesma pessoa ocupa as duas presidências: um usuário com os dois perfis
        $this->presidente->assignRole('presidente_deliberativo');
        $p = $this->preparar();

        $this->actingAs($this->presidente)->get("/prestacoes/{$p->id}")->assertOk();
        $this->enviar($p);
        $this->assertSame('em_analise', $p->fresh()->status);

        // Só com o perfil do Conselho Deliberativo também enxerga as prestações
        $cd = User::factory()->create();
        $cd->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $cd->assignRole('presidente_deliberativo');
        $this->actingAs($cd)->get("/prestacoes/{$p->id}")->assertOk();
    }

    private function pagamento(Associado $a, string $data, string $status = 'pago'): \App\Models\Pagamento
    {
        return \App\Models\Pagamento::create([
            'associado_id' => $a->id, 'associado_nome' => $a->nome, 'associado_cpf' => $a->cpf,
            'valor' => 86.30, 'mes_referencia' => substr($data, 0, 8) . '01', 'data_pagamento' => $data,
            'metodo_pagamento' => 'pix', 'tipo' => 'mensalidade', 'status' => $status,
        ]);
    }

    public function test_pagamento_em_mes_enviado_ao_conselho_e_bloqueado(): void
    {
        $a = Associado::forceCreate(['nome' => 'Associado Pagante', 'cpf' => '52998224725']);
        $antigo = $this->pagamento($a, '2026-11-05'); // pago antes do envio

        $p = $this->preparar();
        $this->enviar($p);

        // Pagamento novo com data do mês fechado
        try {
            $this->pagamento($a, '2026-11-25');
            $this->fail('Pagamento em mês fechado deveria ser recusado');
        } catch (DomainException $e) {
            $this->assertStringContainsString('fechado', $e->getMessage());
        }

        // Mudar o valor ou apagar o pagamento antigo também
        foreach ([fn () => $antigo->update(['valor' => 100]), fn () => $antigo->delete()] as $acao) {
            try {
                $acao();
                $this->fail('Alterar pagamento de mês fechado deveria ser recusado');
            } catch (DomainException $e) {
                $this->assertStringContainsString('fechado', $e->getMessage());
            }
        }

        // Mudar só a observação não mexe nos números: pode
        $antigo->refresh();
        $this->assertSame('86.30', (string) $antigo->valor); // a tentativa recusada não gravou
        $antigo->update(['observacao' => 'Recibo entregue']);
        $this->assertSame('Recibo entregue', $antigo->fresh()->observacao);

        // Mês seguinte continua aberto
        $this->pagamento($a, '2026-12-02');
        $this->assertSame(2, \App\Models\Pagamento::count());

        // Pela tela: mensagem para o usuário, sem erro 500
        $this->actingAs($this->tesoureiro)->post("/pagamentos/store/{$a->id}", [
            'valor' => '86,30', 'data_pagamento' => '2026-11-26', 'mes_referencia' => '10/2026', 'tipo' => 'mensalidade',
        ])->assertRedirect()->assertSessionHas('error', fn ($m) => str_contains($m, 'fechado'));

        $this->actingAs($this->tesoureiro)->delete("/pagamentos/destroy/{$antigo->id}")
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'fechado'));
        $this->assertNotNull($antigo->fresh());
    }

    public function test_importacao_de_pagamentos_em_mes_fechado_e_recusada(): void
    {
        $p = $this->preparar();
        $this->enviar($p);

        $this->actingAs($this->tesoureiro)->post('/importar-pagamentos/processar', [
            'dados' => json_encode([['cpf' => '52998224725', 'valor' => '86,30', 'mes_referencia' => '11/2026']]),
            'data_pagamento' => '2026-11-28',
        ])->assertSessionHas('error', fn ($m) => str_contains($m, 'fechado'));
    }
}
