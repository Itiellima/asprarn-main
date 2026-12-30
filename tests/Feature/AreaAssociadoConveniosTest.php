<?php

namespace Tests\Feature;

use App\Models\Advogado;
use App\Models\Associado;
use App\Models\AtendimentoPedido;
use App\Models\Cobranca;
use App\Models\CobrancaTipo;
use App\Models\ConvenioGuia;
use App\Models\ConvenioServico;
use App\Models\Empresa;
use App\Models\JogoPontuacao;
use App\Models\ProtocoloUnidade;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Minha Página acolhedora, pedido de atendimento, convênios com acesso da empresa e jogos (25/12/2026) */
class AreaAssociadoConveniosTest extends TestCase
{
    use RefreshDatabase;

    private Associado $a;
    private User $ua;
    private Empresa $clinica;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->a = Associado::forceCreate(['nome' => 'SARGENTO FULANO', 'cpf' => '52998224725', 'categoria' => 'efetivo']);
        $this->ua = User::factory()->create(['associado_id' => $this->a->id, 'name' => 'SARGENTO FULANO']);
        $this->ua->assignRole('associado');
        $this->clinica = Empresa::forceCreate(['nome' => 'Clínica MULTIFAM', 'tipo_convenio' => 'Saúde', 'convenio_ativo' => true]);
    }

    public function test_minha_pagina_acolhedora_e_o_que_voce_precisa(): void
    {
        $this->actingAs($this->ua)->get('/dashboard')->assertOk()->assertSee('Que bom ter você aqui')->assertSee('Marcar atendimento')->assertSee('Espaço de lazer');
        $this->actingAs($this->ua)->get(route('minha-area.servicos'))->assertOk()->assertSee('O que você precisa?')->assertSee('Convênios');
    }

    public function test_pedido_de_atendimento_vira_atendimento_marcado(): void
    {
        $this->actingAs($this->ua)->post(route('minha-area.atendimento.pedir'), ['area' => 'juridico', 'modalidade' => 'online', 'assunto' => 'Dúvida sobre a promoção', 'preferencia' => 'terça à tarde'])
            ->assertSessionHas('success');
        $p = AtendimentoPedido::firstOrFail();

        $sec = User::factory()->create();
        $sec->assignRole('moderador');
        $this->actingAs($sec)->get(route('atendimentos.pedidos'))->assertOk()->assertSee('Dúvida sobre a promoção');
        $this->actingAs($sec)->get(route('atendimentos.create', ['associado' => $this->a->id, 'pedido' => $p->id]))->assertOk()->assertSee('Pedido do associado');
        $adv = Advogado::forceCreate(['nome' => 'Dr. Advogado', 'oab' => 'RN 1', 'ativo' => true]);
        $this->actingAs($sec)->post(route('atendimentos.store'), ['associado_id' => $this->a->id, 'advogado_id' => $adv->id, 'data_hora' => now()->addDays(3)->setTime(10, 0)->format('Y-m-d H:i'),
            'modalidade' => 'online', 'link' => 'https://meet.example/abc', 'assunto' => 'Dúvida sobre a promoção', 'pedido_id' => $p->id, 'para' => 'associado'])->assertRedirect();
        $this->assertSame('agendado', $p->fresh()->status);
        $this->assertDatabaseHas('notificacoes', ['associado_id' => $this->a->id, 'titulo' => 'Atendimento marcado']);
    }

    public function test_guia_sai_na_hora_empresa_confirma_e_nao_ve_guia_de_outra(): void
    {
        $s = ConvenioServico::create(['empresa_id' => $this->clinica->id, 'nome' => 'Consulta clínica geral', 'valor_associado' => 30, 'valor_tabela' => 150, 'validade_dias' => 15, 'ativo' => true, 'dependentes' => true, 'exige_em_dia' => true]);
        $this->actingAs($this->ua)->get(route('minha-area.convenios'))->assertOk()->assertSee('Clínica MULTIFAM')->assertSee('Pedir guia');
        $this->actingAs($this->ua)->post(route('minha-area.convenios.pedir', $s), ['para' => 'dependente', 'dependente' => 'Maria Filha', 'parentesco' => 'filha'])->assertRedirect();
        $g = ConvenioGuia::firstOrFail();
        $this->assertSame('autorizada', $g->status);
        $this->assertSame('Maria Filha', $g->beneficiario);
        $this->actingAs($this->ua)->get(route('minha-area.guia', $g))->assertOk()->assertSee($g->codigo);

        $rec = User::factory()->create(['empresa_id' => $this->clinica->id]);
        $rec->assignRole('conveniado');
        $this->actingAs($rec)->get('/dashboard')->assertRedirect(route('conveniado.index'));
        $this->actingAs($rec)->get(route('conveniado.index', ['busca' => '529.982.247-25']))->assertOk()->assertSee($g->codigo)->assertSee('Maria Filha')->assertDontSee('52998224725');
        $this->actingAs($rec)->post(route('conveniado.confirmar', $g), ['profissional' => 'Dra. Ana'])->assertSessionHas('success');
        $this->assertSame('realizada', $g->fresh()->status);
        $this->actingAs($rec)->post(route('conveniado.confirmar', $g))->assertSessionHas('error'); // não usa duas vezes

        // Outra empresa não vê nem confirma
        $acad = Empresa::forceCreate(['nome' => 'Academia', 'convenio_ativo' => true]);
        $out = User::factory()->create(['empresa_id' => $acad->id]);
        $out->assignRole('conveniado');
        $this->actingAs($out)->get(route('conveniado.index', ['busca' => $g->codigo]))->assertDontSee('Maria Filha');
        // Empresa não entra em nada da ASPRA
        $this->actingAs($rec)->get(route('associado.index'))->assertRedirect();
    }

    public function test_regras_de_direito_e_autorizacao_da_diretoria_social(): void
    {
        $s = ConvenioServico::create(['empresa_id' => $this->clinica->id, 'nome' => 'Exame de sangue', 'categorias' => ['benemerito'], 'validade_dias' => 30, 'ativo' => true, 'exige_em_dia' => true]);
        $this->actingAs($this->ua)->post(route('minha-area.convenios.pedir', $s), ['para' => 'titular'])->assertSessionHas('error');

        $s->update(['categorias' => [], 'exige_autorizacao' => true]);
        $tipo = CobrancaTipo::where('nome', 'Mensalidade social')->first();
        Cobranca::forceCreate(['ano' => 2026, 'sequencial' => 1, 'numero' => '000001/2026', 'associado_id' => $this->a->id, 'tipo_id' => $tipo->id, 'descricao' => 'Mensalidade', 'valor' => 35, 'vencimento' => now()->subDays(45), 'status' => 'pendente']);
        $this->actingAs($this->ua)->post(route('minha-area.convenios.pedir', $s), ['para' => 'titular'])->assertSessionHas('error', fn ($m) => str_contains($m, 'atraso'));
        Cobranca::query()->update(['status' => 'paga']);

        $this->actingAs($this->ua)->post(route('minha-area.convenios.pedir', $s), ['para' => 'titular']);
        $g = ConvenioGuia::firstOrFail();
        $this->assertSame('pendente', $g->status);

        $dsoc = User::factory()->create();
        $dsoc->assignRole('membro_setor');
        ProtocoloUnidade::where('sigla', 'DSOC')->firstOrFail()->usuarios()->attach($dsoc->id);
        $this->actingAs($dsoc)->get(route('convenios.index'))->assertOk()->assertSee($g->codigo);
        $this->actingAs($dsoc)->post(route('convenios.guias.decidir', $g), ['decisao' => 'autorizar'])->assertSessionHas('success');
        $this->assertTrue($g->fresh()->valida());

        $fin = User::factory()->create();
        $fin->assignRole('financeiro');
        $this->actingAs($fin)->get(route('convenios.index'))->assertForbidden();
    }

    public function test_jogos_pontuam_e_ranking(): void
    {
        $this->actingAs($this->ua)->get(route('minha-area.jogos'))->assertOk()->assertSee('Quiz da ASPRA')->assertSee('Jogo da memória');
        $this->actingAs($this->ua)->postJson(route('minha-area.jogos.pontuar'), ['jogo' => 'quiz', 'pontos' => 60])->assertJson(['ok' => true, 'total' => 60]);
        $this->actingAs($this->ua)->postJson(route('minha-area.jogos.pontuar'), ['jogo' => 'quiz', 'pontos' => 999])->assertStatus(422);
        $this->actingAs($this->ua)->get(route('minha-area.jogos'))->assertSee('Sargento');
        $this->assertSame(1, JogoPontuacao::count());
    }

    public function test_plano_do_associado_libera_servico_por_plano(): void
    {
        $plano = \App\Models\Plano::forceCreate(['nome' => 'Plano Família', 'preco' => 30, 'ativo' => true]);
        $s = ConvenioServico::create(['empresa_id' => $this->clinica->id, 'nome' => 'Consulta psicológica', 'planos' => [$plano->id], 'validade_dias' => 30, 'ativo' => true, 'exige_em_dia' => false]);
        $this->actingAs($this->ua)->get(route('minha-area.convenios'))->assertSee('Este serviço faz parte de um plano que você não tem.');

        $sec = User::factory()->create(); $sec->assignRole('moderador');
        $this->actingAs($sec)->get(route('associado.edit', $this->a->id))->assertOk()->assertSee('Plano do associado')->assertSee('Plano Família');
        $this->actingAs($sec)->post(route('associado.plano.store', $this->a->id), ['plano_id' => $plano->id, 'data_inicio' => now()->toDateString()])->assertSessionHas('success');
        $this->assertSame('Plano Família', $this->a->fresh()->planoAtual()?->nome);
        $this->actingAs($this->ua)->get(route('minha-area.convenios'))->assertDontSee('Este serviço faz parte de um plano que você não tem.');
        $this->actingAs($this->ua)->get(route('associado.informacoes', $this->a->id))->assertOk()->assertSee('Plano Família')->assertSee('Categoria');

        // Encerrar hoje: deixa de valer na hora
        $v = \Illuminate\Support\Facades\DB::table('associado_plano')->where('associado_id', $this->a->id)->value('id');
        $this->actingAs($sec)->post(route('associado.plano.encerrar', [$this->a->id, $v]))->assertSessionHas('success');
        $this->assertNull($this->a->fresh()->planoAtual());
    }

    /** Cria dois planos, um serviço só do segundo e devolve [básico, família, função que grava pela tela] */
    private function doisPlanos(): array
    {
        $basico = \App\Models\Plano::forceCreate(['nome' => 'Plano Básico', 'preco' => 20, 'ativo' => true]);
        $familia = \App\Models\Plano::forceCreate(['nome' => 'Plano Família', 'preco' => 30, 'ativo' => true]);
        ConvenioServico::create(['empresa_id' => $this->clinica->id, 'nome' => 'Consulta psicológica', 'planos' => [$familia->id], 'validade_dias' => 30, 'ativo' => true, 'exige_em_dia' => false]);
        $sec = User::factory()->create();
        $sec->assignRole('moderador');
        $salvar = fn ($plano, $inicio, $fim = null) => $this->actingAs($sec)->post(route('associado.plano.store', $this->a->id),
            ['plano_id' => $plano->id, 'data_inicio' => $inicio->toDateString(), 'data_fim' => $fim?->toDateString()])->assertSessionHas('success');

        return [$basico, $familia, $salvar, $sec];
    }

    private function vinculo($plano): object
    {
        return \Illuminate\Support\Facades\DB::table('associado_plano')->where('associado_id', $this->a->id)->where('plano_id', $plano->id)->first();
    }

    public function test_troca_de_plano_com_data_futura_mantem_o_atual_ate_a_vespera(): void
    {
        $naoTem = 'Este serviço faz parte de um plano que você não tem.';
        [$basico, $familia, $salvar, $sec] = $this->doisPlanos();
        $salvar($basico, now()->subMonth());
        $inicio = now()->addDays(10);
        $salvar($familia, $inicio);

        $this->assertSame('Plano Básico', $this->a->fresh()->planoAtual()?->nome);
        $this->assertSame($inicio->copy()->subDay()->toDateString(), $this->vinculo($basico)->data_fim);
        $this->actingAs($this->ua)->get(route('minha-area.convenios'))->assertSee($naoTem);
        $this->actingAs($sec)->get(route('associado.edit', $this->a->id))->assertSee('ainda vai começar');

        $this->travelTo($inicio->copy()->subDay()->setTime(12, 0));
        $this->assertSame('Plano Básico', $this->a->fresh()->planoAtual()?->nome);
        $this->travelTo($inicio->copy()->setTime(12, 0));
        $this->assertSame('Plano Família', $this->a->fresh()->planoAtual()?->nome);
        $this->actingAs($this->ua)->get(route('minha-area.convenios'))->assertDontSee($naoTem);
    }

    public function test_plano_com_inicio_anterior_ao_atual_nao_deixa_fim_antes_do_inicio(): void
    {
        [$basico, $familia, $salvar] = $this->doisPlanos();
        $salvar($basico, now()->subDays(5));
        $salvar($familia, now()->subDays(20));

        $this->assertSame('Plano Família', $this->a->fresh()->planoAtual()?->nome);
        $v = $this->vinculo($basico);
        $this->assertFalse((bool) $v->ativo);
        $this->assertSame($v->data_inicio, $v->data_fim);
    }

    public function test_registrar_plano_ja_terminado_nao_derruba_o_atual_e_cancelar_futuro_nao_inverte_datas(): void
    {
        [$basico, $familia, $salvar, $sec] = $this->doisPlanos();
        $salvar($basico, now()->subDays(5));
        $salvar($familia, now()->subDays(60), now()->subDays(30));
        $this->assertSame('Plano Básico', $this->a->fresh()->planoAtual()?->nome);
        $this->assertNull($this->vinculo($basico)->data_fim);

        \Illuminate\Support\Facades\DB::table('associado_plano')->where('plano_id', $familia->id)->delete();
        $salvar($familia, now()->addDays(10));
        $v = $this->vinculo($familia);
        $this->actingAs($sec)->post(route('associado.plano.encerrar', [$this->a->id, $v->id]))->assertSessionHas('success');
        $v = $this->vinculo($familia);
        $this->assertFalse((bool) $v->ativo);
        $this->assertSame($v->data_inicio, $v->data_fim);
    }
}
