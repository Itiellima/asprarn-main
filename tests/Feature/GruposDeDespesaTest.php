<?php

namespace Tests\Feature;

use App\Models\Financeiro\Publicacao;
use App\Models\FinanceiroCategoria;
use App\Models\FinanceiroGrupoDespesa;
use App\Models\PrestacaoContas;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Plano de contas da tesouraria: grupos de despesa (benefício ao associado e outros), editáveis, e a Transparência por grupo */
class GruposDeDespesaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_plano_de_contas_da_planilha_vem_cadastrado(): void
    {
        $beneficio = FinanceiroGrupoDespesa::where('beneficio_associado', true)->firstOrFail();
        $this->assertSame('Benefício ao associado', $beneficio->nome);
        $this->assertTrue($beneficio->categorias()->where('nome', 'Honorários Advogado(a)')->where('codigo', '6.3')->exists());
        $this->assertSame('Despesas fixas', FinanceiroCategoria::where('nome', 'Aluguel')->first()->grupo->nome);
        $this->assertTrue(FinanceiroCategoria::where('tipo', 'receita')->where('codigo', '1.1')->where('nome', 'Mensalidade - Consignações')->exists());
        $this->assertFalse(FinanceiroCategoria::where('nome', 'like', 'Personalizado%')->exists());
    }

    public function test_tesouraria_renomeia_grupo_e_muda_categorias(): void
    {
        $t = User::factory()->create(['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
        $t->assignRole('financeiro');
        $grupo = FinanceiroGrupoDespesa::where('nome', 'Outras despesas')->firstOrFail();
        $juros = FinanceiroCategoria::where('nome', 'Juros')->firstOrFail();
        $tarifas = FinanceiroCategoria::where('nome', 'Tarifas Bancárias')->firstOrFail();

        $this->actingAs($t)->put(route('financeiro.grupos.update', $grupo), ['nome' => 'Despesas bancárias', 'ativo' => 1, 'categorias' => ['0', $juros->id, $tarifas->id]])
            ->assertSessionHas('success');
        $this->assertSame('Despesas bancárias', $grupo->fresh()->nome);
        $this->assertSame(['Juros', 'Tarifas Bancárias'], $grupo->categorias()->orderBy('nome')->pluck('nome')->all());

        // Tabela das despesas: renomear e mudar de grupo de uma vez
        $beneficio = FinanceiroGrupoDespesa::where('beneficio_associado', true)->first();
        $this->actingAs($t)->post(route('financeiro.grupos.classificar'), ['categorias' => [$juros->id => ['codigo' => '5.3', 'nome' => 'Juros bancários', 'grupo_id' => $beneficio->id]]])
            ->assertSessionHas('success');
        $this->assertSame(['Juros bancários', $beneficio->id], [$juros->fresh()->nome, $juros->fresh()->grupo_id]);

        $this->actingAs($t)->post(route('financeiro.grupos.store'), ['nome' => 'Assistência social', 'beneficio_associado' => 1])->assertSessionHas('success');
        $this->assertTrue(FinanceiroGrupoDespesa::where('nome', 'Assistência social')->where('beneficio_associado', true)->exists());
        $this->actingAs($t)->get(route('financeiro.grupos.index'))->assertOk()->assertSee('Benefício ao associado');
    }

    public function test_transparencia_mostra_grupos_e_percentual_de_beneficio(): void
    {
        PrestacaoContas::forceCreate(['competencia' => '2026-01-01', 'status' => 'aprovada', 'hash_resumo' => str_repeat('a', 64),
            'resumo' => ['despesas_por_categoria' => ['Honorários Advogado(a)' => ['valor' => 600], 'Aluguel' => ['valor' => 400]], 'receitas_por_categoria' => []],
            'receitas' => 0, 'despesas' => 1000, 'saldo_final' => 0]);
        Publicacao::create(['periodicidade' => 'mensal', 'nome' => 'Janeiro', 'inicio' => '2026-01-01', 'fim' => '2026-01-01', 'status' => 'publicada']);
        $a = User::factory()->create();
        $a->assignRole('associado');

        $this->actingAs($a)->get('/transparencia?periodicidade=mensal')->assertOk()
            ->assertSee('Benefício ao associado')->assertSee('Despesas fixas')
            ->assertSee('60,0%')->assertSee('das despesas foram para', false);
    }
}
