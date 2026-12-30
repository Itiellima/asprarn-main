<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\FinanceiroLancamento;
use App\Models\FolhaConsignacao;
use App\Models\Pagamento;
use App\Models\User;
use App\Support\LeitorPlanilha;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PlanilhaFake;
use Tests\TestCase;

class FolhaConsignacaoTest extends TestCase
{
    use RefreshDatabase;

    private User $financeiro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->financeiro = User::factory()->create();
        $this->financeiro->assignRole('financeiro');
    }

    private function associado(string $nome, string $cpf): Associado
    {
        return Associado::forceCreate(['nome' => $nome, 'cpf' => $cpf]);
    }

    private function importar(array $descontos, ?array $secretarias = null, int $serial = 46296)
    {
        $nome = 'relatorio_pagamento_677_' . $serial . '.xlsx';

        return $this->actingAs($this->financeiro)->post('/folhas', array_filter([
            'detalhada' => PlanilhaFake::folha($descontos, $serial, $nome),
            'resumo' => $secretarias ? PlanilhaFake::resumo($secretarias) : null,
        ]));
    }

    public function test_leitor_le_xlsx_com_titulo_acima_do_cabecalho(): void
    {
        $arquivo = PlanilhaFake::folha([['FULANO', '04281153007', 86.3]]);

        $linhas = (new LeitorPlanilha())->ler($arquivo->getRealPath(), 'a.xlsx', ['cpf', 'valor']);

        $this->assertCount(1, $linhas);
        $this->assertSame('FULANO', $linhas[0]['nome']);
        $this->assertSame(4281153007, $linhas[0]['cpf']); // o Excel guarda sem o zero da frente
        $this->assertSame('2026-10-01', LeitorPlanilha::dataExcel($linhas[0]['mes_referencia']));
    }

    public function test_importa_para_conferencia_e_liga_pelo_cpf(): void
    {
        $fulano = $this->associado('Fulano de Tal', '04281153007');

        $this->importar(
            [['FULANO DE TAL', '04281153007', 86.3], ['SEM CADASTRO', '52998224725', 86.3]],
            [['POLICIA MILITAR PM', 172.6, 5.18]]
        )->assertRedirect();

        $folha = FolhaConsignacao::firstOrFail();
        $this->assertSame('conferencia', $folha->status);
        $this->assertSame('2026-10-01', $folha->competencia->toDateString());
        $this->assertSame('172.60', (string) $folha->valor_bruto);
        $this->assertSame('5.18', (string) $folha->valor_retencao);
        $this->assertSame('167.42', (string) $folha->valor_liquido);
        $this->assertSame(2, $folha->qtd_cpfs);

        // CPF sem o zero foi completado e ligado ao associado
        $this->assertSame($fulano->id, $folha->itens()->where('cpf', '04281153007')->value('associado_id'));
        $this->assertNull($folha->itens()->where('cpf', '52998224725')->value('associado_id'));

        // Nada lançado ainda
        $this->assertSame(0, Pagamento::count());
    }

    public function test_nao_importa_a_mesma_planilha_nem_a_mesma_competencia_duas_vezes(): void
    {
        $arquivo = PlanilhaFake::folha([['FULANO', '04281153007', 86.3]]);
        $this->actingAs($this->financeiro)->post('/folhas', ['detalhada' => $arquivo]);

        $copia = PlanilhaFake::folha([['FULANO', '04281153007', 86.3]]);
        $this->actingAs($this->financeiro)->post('/folhas', ['detalhada' => $copia])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'já foi importada'));

        // Mesma competência com conteúdo diferente
        $this->importar([['OUTRO', '52998224725', 86.3]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'em conferência'));

        $this->assertSame(1, FolhaConsignacao::count());
    }

    public function test_conferencia_aponta_os_problemas(): void
    {
        $saiu = $this->associado('Saiu da Folha', '11144477735');
        $this->associado('Continua', '04281153007');
        $diferente = $this->associado('Valor Diferente', '39053344705');
        $plano = \App\Models\Plano::create(['nome' => 'Praça ativo', 'preco' => 86.30, 'ativo' => true]);
        $diferente->planos()->attach($plano->id, ['data_inicio' => '2026-01-01', 'ativo' => true]);
        $this->associado('Bloqueado', '86288366757');
        $marcado = $this->associado('Desfiliado Descontado', '15350946056');
        // Desfiliado pelo campo fixo (não pela situação, que é etiqueta livre)
        $marcado->forceFill(['desfiliado_em' => '2026-08-01'])->save();
        $this->associado('Paga por Pix', '71428793860');

        // Folha anterior (setembro) já confirmada
        $this->importar([['SAIU DA FOLHA', '11144477735', 86.3], ['CONTINUA', '04281153007', 86.3]], null, 46266);
        $setembro = FolhaConsignacao::firstOrFail();
        $this->actingAs($this->financeiro)->post("/folhas/{$setembro->id}/confirmar", ['data_credito' => '2026-09-30']);

        // Outubro
        $this->importar([
            ['CONTINUA', '04281153007', 86.3],
            ['VALOR DIFERENTE', '39053344705', 42.5],
            ['DESFILIADO DESCONTADO', '15350946056', 86.3],
            ['ESTRANHO', '52998224725', 86.3],
            ['CONTINUA', '04281153007', 86.3, 'MENSALIDADE', 'PENSIONISTA'],
            ['BLOQUEADO', '86288366757', 1.0],
        ]);
        $outubro = FolhaConsignacao::latest('id')->firstOrFail();

        $resposta = $this->actingAs($this->financeiro)->get("/folhas/{$outubro->id}")->assertOk();
        $resposta->assertSee('Saiu da Folha')->assertSee('ESTRANHO')->assertSee('DESFILIADO DESCONTADO')->assertSee('Desconto simbólico');

        $c = app(\App\Services\Consignacao\FolhaConsignacaoService::class)->conciliacao($outubro);
        $this->assertSame(['11144477735'], $c['sairam']->pluck('cpf')->all());
        $this->assertSame(['52998224725'], $c['sem_cadastro']->map(fn ($x) => $x['item']->cpf)->all());
        $this->assertSame('86.30', $c['valor_padrao']);
        // Compara com o plano do associado (quem não tem plano não entra)
        $this->assertSame(['39053344705'], $c['valor_diferente']->map(fn ($x) => $x['item']->cpf)->all());
        $this->assertSame(86.3, $c['valor_diferente']->first()['esperado']);
        // R$ 1,00 é o desconto simbólico usado para bloquear no Consig: fica separado
        $this->assertSame(['86288366757'], $c['simbolicos']->map(fn ($x) => $x['item']->cpf)->all());
        $this->assertSame(['15350946056'], $c['desfiliados_descontados']->pluck('cpf')->all());
        $this->assertSame(['04281153007'], $c['mais_de_um']->map(fn ($x) => $x['item']->cpf)->all());
        $this->assertContains('Paga por Pix', $c['fora_da_folha']->pluck('nome')->all());
        $this->assertNotContains('Desfiliado Descontado', $c['fora_da_folha']->pluck('nome')->all());
    }

    public function test_conferencia_so_usa_o_plano_em_vigor(): void
    {
        $servico = app(\App\Services\Consignacao\FolhaConsignacaoService::class);
        $novo = \App\Models\Plano::create(['nome' => 'Plano novo', 'preco' => 112.85, 'ativo' => true]);
        $atual = \App\Models\Plano::create(['nome' => 'Plano atual', 'preco' => 86.30, 'ativo' => true]);
        $vencido = $this->associado('Plano Vencido', '39053344705');
        $vencido->planos()->attach($novo->id, ['data_inicio' => now()->subYear()->toDateString(), 'data_fim' => now()->subDay()->toDateString(), 'ativo' => true]);
        $troca = $this->associado('Vai Trocar', '04281153007');
        $troca->planos()->attach($atual->id, ['data_inicio' => now()->subYear()->toDateString(), 'data_fim' => now()->addDays(9)->toDateString(), 'ativo' => true]);
        $troca->planos()->attach($novo->id, ['data_inicio' => now()->addDays(10)->toDateString(), 'ativo' => true]);

        $this->importar([['PLANO VENCIDO', '39053344705', 86.3], ['VAI TROCAR', '04281153007', 86.3]]);
        $c = $servico->conciliacao(FolhaConsignacao::latest('id')->firstOrFail());

        $this->assertCount(0, $c['valor_diferente'], 'Nem o plano vencido nem o que ainda vai começar contam');
    }

    public function test_confirmar_gera_pagamentos_e_lanca_no_financeiro(): void
    {
        $fulano = $this->associado('Fulano', '04281153007');
        $beltrano = $this->associado('Beltrano', '11144477735');

        // Beltrano já tinha a mensalidade de outubro registrada (ex.: CSV antigo)
        Pagamento::create([
            'associado_id' => $beltrano->id, 'valor' => 86.3, 'mes_referencia' => '2026-10-01', 'data_pagamento' => '2026-10-20',
            'metodo_pagamento' => 'pix', 'tipo' => 'mensalidade', 'status' => 'pago',
        ]);

        $this->importar([
            ['FULANO', '04281153007', 86.3],
            ['FULANO', '04281153007', 86.3, 'MENSALIDADE', 'PENSIONISTA'],
            ['FULANO', '04281153007', 17.0, 'BENEFICIOS'],
            ['BELTRANO', '11144477735', 86.3],
            ['SEM CADASTRO', '52998224725', 86.3],
        ], [['POLICIA MILITAR PM', 275.9, 8.28], ['SECRETARIA DA EDUC SEEC', 86.3, 86.3]]);
        $folha = FolhaConsignacao::firstOrFail();

        $this->actingAs($this->financeiro)->post("/folhas/{$folha->id}/confirmar", ['data_credito' => '2026-11-05'])
            ->assertSessionHas('success');

        $folha->refresh();
        $this->assertSame('confirmada', $folha->status);
        $this->assertSame($this->financeiro->id, $folha->confirmado_por);

        // Fulano: uma mensalidade (as duas somadas) e um benefício
        $mensalidade = Pagamento::where('associado_id', $fulano->id)->where('tipo', 'mensalidade')->firstOrFail();
        $this->assertSame('172.60', (string) $mensalidade->valor);
        $this->assertSame('desconto_em_folha', $mensalidade->metodo_pagamento);
        $this->assertSame('2026-11-05', $mensalidade->data_pagamento->toDateString());
        $this->assertTrue(Pagamento::where('associado_id', $fulano->id)->where('tipo', 'beneficios')->where('valor', 17)->exists());

        // Beltrano mantido como estava
        $this->assertSame(1, Pagamento::where('associado_id', $beltrano->id)->count());
        $this->assertSame('pix', Pagamento::where('associado_id', $beltrano->id)->value('metodo_pagamento'));

        // Financeiro: CPFs sem cadastro numa receita e a retenção como despesa
        $semCadastro = FinanceiroLancamento::where('origem', 'folha_consignacao')->where('tipo', 'receita')->firstOrFail();
        $this->assertSame('86.30', (string) $semCadastro->valor);
        $retencao = FinanceiroLancamento::where('categoria_nome', 'FUNDEB')->firstOrFail();
        $this->assertSame('8.28', (string) $retencao->valor);
        $this->assertSame('pago', $retencao->situacao);
        $this->assertTrue($retencao->veioDePagamento()); // não se edita pelo financeiro

        // Secretaria com 100% retido = repasse em atraso: sai do caixa e fica a receber do governo
        $this->assertSame('86.30', (string) FinanceiroLancamento::where('categoria_nome', 'Repasse retido pelo governo (em atraso)')->value('valor'));
        $aReceber = FinanceiroLancamento::where('categoria_nome', 'Repasse em atraso (Governo do RN)')->firstOrFail();
        $this->assertSame('pendente', $aReceber->situacao);
        $this->assertSame('86.30', (string) $aReceber->valor);
        $this->assertSame('86.30', (string) $folha->valor_repasse_atraso);

        // Quando o governo paga, a tesouraria dá baixa normalmente
        app(\App\Services\Financeiro\LancamentoService::class)->pagar($aReceber, '2026-12-10');
        $this->assertSame('pago', $aReceber->fresh()->situacao);
        try {
            app(\App\Services\Financeiro\LancamentoService::class)->excluir($retencao);
            $this->fail('A retenção gerada pela folha não pode ser apagada pelo financeiro');
        } catch (\DomainException) {
        }

        // Não confirma duas vezes nem cancela depois de confirmada
        $this->actingAs($this->financeiro)->post("/folhas/{$folha->id}/confirmar", ['data_credito' => '2026-11-05'])->assertSessionHas('error');
        $this->actingAs($this->financeiro)->delete("/folhas/{$folha->id}")->assertSessionHas('error');
        $this->assertSame(2, Pagamento::where('origem', 'folha_consignacao')->count()); // mensalidade e benefício do Fulano
    }

    public function test_retencao_informada_na_confirmacao_quando_nao_veio_o_resumo(): void
    {
        $this->associado('Fulano', '04281153007');
        $this->importar([['FULANO', '04281153007', 86.3]]);
        $folha = FolhaConsignacao::firstOrFail();
        $this->assertNull($folha->valor_retencao);

        $this->actingAs($this->financeiro)->post("/folhas/{$folha->id}/confirmar", ['data_credito' => '2026-11-05', 'retencao' => '2,59']);

        $folha->refresh();
        $this->assertSame('2.59', (string) $folha->valor_retencao);
        $this->assertSame('83.71', (string) $folha->valor_liquido);
    }

    public function test_cancelar_folha_em_conferencia_libera_nova_importacao(): void
    {
        $this->importar([['FULANO', '04281153007', 86.3]]);
        $folha = FolhaConsignacao::firstOrFail();

        $this->actingAs($this->financeiro)->delete("/folhas/{$folha->id}")->assertRedirect(route('folhas.index'));
        $this->assertSame('cancelada', $folha->fresh()->status);

        $this->importar([['FULANO', '04281153007', 86.3], ['OUTRO', '11144477735', 86.3]])->assertRedirect();
        $this->assertSame(2, FolhaConsignacao::count());
    }

    public function test_arquivo_sem_cabecalho_ou_formato_errado(): void
    {
        $semCabecalho = PlanilhaFake::xlsx([['qualquer', 'coisa'], ['1', '2']], 'x.xlsx');
        $this->actingAs($this->financeiro)->post('/folhas', ['detalhada' => $semCabecalho])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'cabeçalho'));

        $pdf = \Illuminate\Http\UploadedFile::fake()->create('folha.pdf', 10, 'application/pdf');
        $this->actingAs($this->financeiro)->post('/folhas', ['detalhada' => $pdf])->assertSessionHasErrors('detalhada');
    }

    public function test_folha_recem_importada_ja_pode_ser_confirmada(): void
    {
        $this->associado('Fulano', '04281153007');
        $servico = app(\App\Services\Consignacao\FolhaConsignacaoService::class);

        $folha = $servico->importar(PlanilhaFake::folha([['FULANO', '04281153007', 86.3]]), null, $this->financeiro)['folha'];

        $this->assertTrue($folha->emConferencia());
        $this->assertSame(1, $servico->confirmar($folha, $this->financeiro, '2026-11-05', null)['pagamentos']);
    }

    public function test_liga_associado_com_cpf_gravado_com_mascara(): void
    {
        // Cadastros antigos têm o CPF com pontos e traço; a folha vem só com números
        $comMascara = $this->associado('Cadastro Antigo', '042.811.530-07');
        $this->associado('Fora da Folha', '529.982.247-25');

        $this->importar([['CADASTRO ANTIGO', '04281153007', 86.3]])->assertRedirect();

        $folha = FolhaConsignacao::firstOrFail();
        $this->assertSame($comMascara->id, $folha->itens()->value('associado_id'));

        $c = app(\App\Services\Consignacao\FolhaConsignacaoService::class)->conciliacao($folha);
        $this->assertCount(0, $c['sem_cadastro']);
        // Só quem de fato não está na folha aparece como "fora da folha"
        $this->assertSame(['Fora da Folha'], $c['fora_da_folha']->pluck('nome')->all());
    }

    public function test_quem_pode_acessar(): void
    {
        $moderador = User::factory()->create();
        $moderador->assignRole('moderador');
        $this->actingAs($moderador)->get('/folhas')->assertRedirect(route('index'));

        $this->actingAs($this->financeiro)->get('/folhas')->assertOk()->assertSee('Folha de consignações');
        $this->actingAs($this->financeiro)->get('/folhas/importar')->assertOk();
    }

    public function test_sem_plano_cadastrado_acusa_so_quem_paga_menos_que_o_valor_mais_comum(): void
    {
        foreach ([['Basico Um', '11144477735'], ['Basico Dois', '04281153007'], ['Basico Tres', '71428793860'],
                  ['Plano Caro', '39053344705'], ['Paga Menos', '86288366757'], ['Bloqueado', '15350946056']] as [$nome, $cpf]) {
            $this->associado($nome, $cpf);
        }

        // Outubro: nenhum associado tem plano cadastrado
        $this->importar([
            ['BASICO UM', '11144477735', 86.3], ['BASICO DOIS', '04281153007', 86.3], ['BASICO TRES', '71428793860', 86.3],
            ['PLANO CARO', '39053344705', 112.85], // plano mais caro: não é erro
            ['PAGA MENOS', '86288366757', 72.3],   // abaixo do básico: suspeito
            ['BLOQUEADO', '15350946056', 1.0],     // simbólico: lista própria
            ['SEM CADASTRO', '52998224725', 46.0], // sem cadastro: lista própria
        ]);
        $outubro = FolhaConsignacao::latest('id')->firstOrFail();

        $c = app(\App\Services\Consignacao\FolhaConsignacaoService::class)->conciliacao($outubro);
        $this->assertSame(86.3, $c['valor_referencia']);
        $this->assertSame(['86288366757'], $c['valor_diferente']->map(fn ($x) => $x['item']->cpf)->all());
        $this->assertSame(86.3, $c['valor_diferente']->first()['esperado']);
        $this->assertFalse($c['valor_diferente']->first()['pelo_plano']);

        $this->actingAs($this->financeiro)->get("/folhas/{$outubro->id}")->assertOk()
            ->assertSee('mais comum (sem plano)')->assertSee('PAGA MENOS');

        // Novembro, depois do reajuste: a referência acompanha a folha (90,00) e quem ficou no valor antigo aparece
        $this->importar([
            ['BASICO UM', '11144477735', 90.0], ['BASICO DOIS', '04281153007', 90.0], ['BASICO TRES', '71428793860', 90.0],
            ['PAGA MENOS', '86288366757', 86.3],
        ], null, 46327);
        $novembro = FolhaConsignacao::latest('id')->firstOrFail();

        $c = app(\App\Services\Consignacao\FolhaConsignacaoService::class)->conciliacao($novembro);
        $this->assertSame(90.0, $c['valor_referencia']);
        $this->assertSame(['86288366757'], $c['valor_diferente']->map(fn ($x) => $x['item']->cpf)->all());
    }

    public function test_folha_de_antes_do_inicio_do_financeiro_registra_so_quem_pagou(): void
    {
        config(['financeiro.inicio' => '2027-01-01']);
        $fulano = $this->associado('Fulano', '04281153007');

        $this->importar([['FULANO', '04281153007', 86.3], ['SEM CADASTRO', '52998224725', 86.3]],
            [['POLICIA MILITAR PM', 86.3, 2.59], ['SECRETARIA DA EDUC SEEC', 86.3, 86.3]]);
        $folha = FolhaConsignacao::firstOrFail();

        $this->actingAs($this->financeiro)->get("/folhas/{$folha->id}")->assertSee('o sistema registra só quem pagou');
        $this->actingAs($this->financeiro)->post("/folhas/{$folha->id}/confirmar", ['data_credito' => '2026-11-05'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'sem lançamentos no financeiro'));

        $this->assertTrue(Pagamento::where('associado_id', $fulano->id)->exists());
        $this->assertSame(0, \App\Models\FinanceiroLancamento::count());
        $this->assertSame('confirmada', $folha->fresh()->status);
    }
}
