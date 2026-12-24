<?php

namespace Tests\Feature;

use App\Models\Aprovacao;
use App\Models\Associado;
use App\Models\MovimentacaoAssociado;
use App\Models\Regional;
use App\Models\Situacao;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DesfiliacaoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $presidente;
    private Situacao $inativo;
    private Situacao $ativo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');

        $this->presidente = User::factory()->create();
        $this->presidente->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $this->presidente->assignRole('presidente');

        $this->ativo = Situacao::create(['nome' => 'Ativo']);
        // Etiqueta que a ASPRA usa para quem saiu (só exibição: o sistema usa associados.desfiliado_em)
        $this->inativo = Situacao::create(['nome' => 'INATIVO']);
    }

    private function associado(string $nome = 'Fulano de Tal', ?Regional $regional = null): Associado
    {
        $a = Associado::forceCreate(['nome' => $nome, 'cpf' => (string) random_int(10000000000, 99999999999), 'regional_id' => $regional?->id]);
        $a->situacoes()->attach($this->ativo->id);

        return $a;
    }

    public function test_associado_novo_conta_como_filiacao(): void
    {
        $this->actingAs($this->admin);
        $a = Associado::forceCreate(['nome' => 'Novo', 'cpf' => '52998224725', 'dt_inclusao' => '2026-12-01']);

        $mov = MovimentacaoAssociado::where('associado_id', $a->id)->firstOrFail();
        $this->assertSame('filiacao', $mov->tipo);
        $this->assertSame('2026-12-01', $mov->data->toDateString());
        $this->assertSame('cadastro', $mov->origem);
    }

    public function test_desfiliar_exige_data_e_motivo_da_lista(): void
    {
        $a = $this->associado();

        $this->actingAs($this->presidente)->post("/associado/{$a->id}/desfiliar", [])
            ->assertSessionHasErrors(['desfiliacao_data', 'desfiliacao_motivo']);

        $this->actingAs($this->presidente)->post("/associado/{$a->id}/desfiliar", [
            'desfiliacao_data' => now()->toDateString(),
            'desfiliacao_motivo' => 'Motivo inventado',
        ])->assertSessionHasErrors(['desfiliacao_motivo']);

        $this->assertNull($a->fresh()->desfiliado_em);
    }

    public function test_desfiliacao_pelo_admin_espera_o_presidente(): void
    {
        $a = $this->associado();

        $this->actingAs($this->admin)->post("/associado/{$a->id}/desfiliar", [
            'desfiliacao_data' => '2026-12-15',
            'desfiliacao_motivo' => 'A pedido do associado',
            'desfiliacao_observacao' => 'Pedido entregue na sede',
        ])->assertSessionHas('success', fn ($m) => str_contains($m, 'Pedido enviado ao presidente'));

        // Nada mudou ainda
        $this->assertNull($a->fresh()->desfiliado_em);
        $this->assertSame(0, MovimentacaoAssociado::where('tipo', 'desfiliacao')->count());

        $pedido = Aprovacao::where('tipo', 'associado_desfiliacao')->firstOrFail();
        $this->actingAs($this->presidente)->withSession(['auth.password_confirmed_at' => time()])
            ->post("/aprovacoes/{$pedido->id}/aprovar")->assertSessionHas('success');

        $this->assertSame('2026-12-15', $a->fresh()->desfiliado_em->toDateString());
        // A etiqueta DESFILIADO é marcada junto (criada se não existir); INATIVO não, porque também marca reserva/reformado
        $this->assertTrue($a->situacoes()->where('nome', 'DESFILIADO')->exists());
        $this->assertFalse($a->situacoes()->whereKey($this->inativo->id)->exists());
        $this->assertTrue($a->situacoes()->whereKey($this->ativo->id)->exists());

        $mov = MovimentacaoAssociado::where('tipo', 'desfiliacao')->firstOrFail();
        $this->assertSame('2026-12-15', $mov->data->toDateString());
        $this->assertSame('A pedido do associado', $mov->motivo);
        $this->assertSame('Pedido entregue na sede', $mov->observacao);

        $this->assertTrue($a->historicoSituacoes()->where('situacao', 'Desfiliado')->whereDate('data_inicio', '2026-12-15')->exists());
    }

    public function test_presidente_desfilia_direto(): void
    {
        $a = $this->associado();

        $this->actingAs($this->presidente)->post("/associado/{$a->id}/desfiliar", [
            'desfiliacao_data' => now()->toDateString(),
            'desfiliacao_motivo' => 'Falecimento',
        ])->assertSessionHas('success');

        $this->assertNotNull($a->fresh()->desfiliado_em);
        $this->assertSame(0, Aprovacao::count());
        $this->assertSame('Falecimento', MovimentacaoAssociado::where('tipo', 'desfiliacao')->value('motivo'));

        // Desfiliar de novo: recusa
        $this->actingAs($this->presidente)->post("/associado/{$a->id}/desfiliar", [
            'desfiliacao_data' => now()->toDateString(),
            'desfiliacao_motivo' => 'Outro',
        ])->assertSessionHas('error', 'Este associado já está desfiliado.');
    }

    public function test_marcar_inativo_a_mao_nao_desfilia(): void
    {
        $a = $this->associado();

        // Situações são etiquetas livres: não pedem autorização e não mudam a filiação
        $this->actingAs($this->admin)->post("/situacao/update/{$a->id}", ['situacoes' => [$this->ativo->id, $this->inativo->id]])
            ->assertSessionHas('success', 'Situação atualizada com sucesso!');

        $this->assertTrue($a->situacoes()->whereKey($this->inativo->id)->exists());
        $this->assertNull($a->fresh()->desfiliado_em);
        $this->assertSame(0, Aprovacao::count());
        $this->assertSame(0, MovimentacaoAssociado::where('tipo', 'desfiliacao')->count());
    }

    public function test_renomear_ou_apagar_a_situacao_nao_afeta_quem_esta_desfiliado(): void
    {
        $a = $this->associado();
        app(\App\Services\MovimentacaoAssociadoService::class)->desfiliar($a, '2026-12-01', 'Inadimplência', null, $this->presidente);

        $etiqueta = Situacao::where('nome', 'DESFILIADO')->firstOrFail();
        $etiqueta->update(['nome' => 'Fora do quadro']);
        $this->assertTrue(app(\App\Services\MovimentacaoAssociadoService::class)->estaDesfiliado($a->fresh()));

        $etiqueta->delete();
        $this->assertTrue(app(\App\Services\MovimentacaoAssociadoService::class)->estaDesfiliado($a->fresh()));
        $this->assertSame(0, app(\App\Services\MovimentacaoAssociadoService::class)->quadroAtual());
    }

    public function test_refiliar_volta_ao_quadro(): void
    {
        $a = $this->associado();
        app(\App\Services\MovimentacaoAssociadoService::class)->desfiliar($a, '2026-11-10', 'Inadimplência', null, $this->presidente);

        // Antes da desfiliação não pode
        $this->actingAs($this->admin)->post("/associado/{$a->id}/refiliar", ['refiliacao_data' => '2026-11-01'])
            ->assertSessionHasErrors(['refiliacao_data']);

        // Refiliar também depende de autorização (decisão do presidente em 24/12/2026)
        $this->actingAs($this->admin)->post("/associado/{$a->id}/refiliar", [
            'refiliacao_data' => '2026-12-01',
            'refiliacao_observacao' => 'Quitou as mensalidades',
        ])->assertSessionHas('success', fn ($m) => str_contains($m, 'Pedido enviado ao presidente'));
        $this->assertNotNull($a->fresh()->desfiliado_em);

        $pedido = Aprovacao::where('tipo', 'associado_refiliacao')->firstOrFail();
        $this->actingAs($this->presidente)->withSession(['auth.password_confirmed_at' => time()])
            ->post("/aprovacoes/{$pedido->id}/aprovar")->assertSessionHas('success');

        $a->refresh();
        $this->assertNull($a->desfiliado_em);
        $this->assertFalse($a->situacoes()->where('nome', 'DESFILIADO')->exists());

        $mov = MovimentacaoAssociado::latest('id')->firstOrFail();
        $this->assertSame('refiliacao', $mov->tipo);
        $this->assertSame('2026-12-01', $mov->data->toDateString());

        // Quem não está desfiliado não é refiliado
        $this->actingAs($this->presidente)->post("/associado/{$a->id}/refiliar", ['refiliacao_data' => '2026-12-01'])
            ->assertSessionHas('error');
    }

    public function test_ficha_mostra_o_botao_certo(): void
    {
        $a = $this->associado();

        $this->actingAs($this->presidente)->get("/associado/show/{$a->id}")
            ->assertOk()->assertSee('Desfiliar')->assertDontSee('Refiliar (voltar ao quadro)');

        app(\App\Services\MovimentacaoAssociadoService::class)->desfiliar($a, '2026-12-01', 'Falecimento', 'Certidão entregue', $this->presidente);

        $this->actingAs($this->presidente)->get("/associado/show/{$a->id}")
            ->assertOk()->assertSee('Desfiliado em 01/12/2026')->assertSee('Falecimento')->assertSee('Refiliar (voltar ao quadro)');
    }

    public function test_carga_inicial_desfilia_quem_esta_inativo(): void
    {
        $saiu = $this->associado('Saiu Antes');
        $saiu->situacoes()->updateExistingPivot($this->ativo->id, ['data_inicio' => null]);
        $saiu->situacoes()->attach($this->inativo->id, ['data_inicio' => '2025-03-10']);
        $ficou = $this->associado('Ficou');

        // Roda a migration de novo, agora com os dados acima
        $migration = require database_path('migrations/2026_12_22_100100_create_movimentacoes_associados_table.php');
        $migration->down();
        $migration->up();

        $this->assertSame('2025-03-10', Associado::find($saiu->id)->desfiliado_em->toDateString());
        $this->assertNull(Associado::find($ficou->id)->desfiliado_em);
        $this->assertSame(1, MovimentacaoAssociado::where('tipo', 'desfiliacao')->where('origem', 'historico')->count());
        $this->assertSame(2, MovimentacaoAssociado::where('tipo', 'filiacao')->where('origem', 'historico')->count());

        // Rodar de novo não duplica
        $migration->up();
        $this->assertSame(1, MovimentacaoAssociado::where('tipo', 'desfiliacao')->count());
    }

    public function test_relatorio_agrupa_por_mes_e_por_dia(): void
    {
        $this->actingAs($this->presidente);
        $a = $this->associado('Primeiro');
        $b = $this->associado('Segundo');

        MovimentacaoAssociado::query()->delete();
        MovimentacaoAssociado::create(['associado_id' => $a->id, 'tipo' => 'filiacao', 'data' => '2026-11-03']);
        MovimentacaoAssociado::create(['associado_id' => $b->id, 'tipo' => 'filiacao', 'data' => '2026-11-03']);
        MovimentacaoAssociado::create(['associado_id' => $a->id, 'tipo' => 'desfiliacao', 'data' => '2026-12-10', 'motivo' => 'Inadimplência']);

        $r = app(\App\Services\MovimentacaoAssociadoService::class)->relatorio(
            \Illuminate\Support\Carbon::parse('2026-11-01'), \Illuminate\Support\Carbon::parse('2026-12-31'), 'mes'
        );
        $this->assertSame(['2026-11', '2026-12'], $r['periodos']->keys()->all());
        $this->assertSame(2, $r['periodos']['2026-11']['filiacoes']);
        $this->assertSame(1, $r['periodos']['2026-12']['desfiliacoes']);
        $this->assertSame(1, $r['totais']['saldo']);
        $this->assertSame(['Inadimplência' => 1], $r['motivos']->all());

        $porDia = app(\App\Services\MovimentacaoAssociadoService::class)->relatorio(
            \Illuminate\Support\Carbon::parse('2026-12-09'), \Illuminate\Support\Carbon::parse('2026-12-11'), 'dia'
        );
        $this->assertSame([0, 1, 0], $porDia['periodos']->pluck('desfiliacoes')->values()->all());

        $this->get('/relatorios/filiacoes-desfiliacoes?agrupar=mes&de=2026-11-01&ate=2026-12-31')
            ->assertOk()->assertSee('Inadimplência')->assertSee('Primeiro');

        $this->get('/relatorios/filiacoes-desfiliacoes/exportar?agrupar=semana&de=2026-11-01&ate=2026-12-31')
            ->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_usuario_de_regional_ve_so_a_propria_regional_no_relatorio(): void
    {
        $caico = Regional::where('nome', 'Regional Caicó')->firstOrFail();
        $mossoro = Regional::where('nome', 'Regional Mossoró')->firstOrFail();

        $a = $this->associado('De Caicó', $caico);
        $b = $this->associado('De Mossoró', $mossoro);
        MovimentacaoAssociado::create(['associado_id' => $a->id, 'tipo' => 'desfiliacao', 'data' => now()->toDateString(), 'regional_id' => $caico->id, 'motivo' => 'Outro']);
        MovimentacaoAssociado::create(['associado_id' => $b->id, 'tipo' => 'desfiliacao', 'data' => now()->toDateString(), 'regional_id' => $mossoro->id, 'motivo' => 'Outro']);

        $coordenador = User::factory()->create(['regional_id' => $caico->id]);
        $coordenador->assignRole('moderador');

        $this->actingAs($coordenador)->get('/relatorios/filiacoes-desfiliacoes?regional=' . $mossoro->id)
            ->assertOk()->assertSee('De Caicó')->assertDontSee('De Mossoró');
    }
}
