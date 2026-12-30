<?php

namespace Tests\Feature;

use App\Models\Plano;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $financeiro = User::factory()->create();
        $financeiro->assignRole('financeiro');
        $this->actingAs($financeiro);
    }

    private function dados(array $extra = []): array
    {
        return array_merge([
            'nome' => 'Plano Básico',
            'beneficios' => ['Assessoria jurídica', 'Convênio médico'],
            'descricao' => 'Plano de entrada',
            'preco' => '1.234,56',
        ], $extra);
    }

    private function plano(): Plano
    {
        return Plano::create([
            'nome' => 'Plano Básico',
            'beneficios' => ['Assessoria jurídica'],
            'descricao' => 'Plano de entrada',
            'preco' => '50.00',
        ]);
    }

    public function test_cria_plano_com_valor_mascarado_e_varios_beneficios(): void
    {
        // Antes, a coluna VARCHAR(255) estourava com poucos benefícios acentuados
        $beneficios = array_fill(0, 5, trim(str_repeat('Benefício com acentuação ', 10)));

        $this->post('/planos/store', $this->dados(['beneficios' => $beneficios]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('planos.index'))
            ->assertSessionHas('success', 'Plano criado com sucesso!');

        $plano = Plano::first();
        $this->assertSame('1234.56', $plano->preco);
        $this->assertSame($beneficios, $plano->beneficios);
    }

    public function test_atualiza_plano_com_valor_mascarado(): void
    {
        $plano = $this->plano();

        $this->put("/planos/update/{$plano->id}", $this->dados(['preco' => '150,00']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('planos.index'));

        $this->assertSame('150.00', $plano->fresh()->preco);
    }

    public function test_atualiza_plano_sem_mexer_no_valor(): void
    {
        // Valor sem vírgula (como vem do banco) continua aceito
        $plano = $this->plano();

        $this->put("/planos/update/{$plano->id}", $this->dados(['preco' => '50.00']))
            ->assertSessionHasNoErrors();

        $this->assertSame('50.00', $plano->fresh()->preco);
    }

    public function test_recusa_valor_invalido(): void
    {
        $this->post('/planos/store', $this->dados(['preco' => 'abc']))
            ->assertSessionHasErrors(['preco' => 'Informe um valor válido.']);

        $this->assertSame(0, Plano::count());
    }

    public function test_recusa_plano_sem_beneficios(): void
    {
        $this->post('/planos/store', $this->dados(['beneficios' => []]))
            ->assertSessionHasErrors(['beneficios' => 'Informe pelo menos um benefício.']);
    }

    public function test_tela_de_edicao_mostra_valor_formatado_e_beneficios(): void
    {
        $plano = $this->plano();

        $this->get("/planos/edit/{$plano->id}")
            ->assertOk()
            ->assertSee('EDITAR PLANO')
            ->assertSee('value="50,00"', false)
            ->assertSee('Assessoria jurídica');
    }

    private function associado(string $nome, ?int $regional = null): \App\Models\Associado
    {
        return \App\Models\Associado::forceCreate(['nome' => $nome, 'cpf' => (string) random_int(10000000000, 99999999999), 'regional_id' => $regional]);
    }

    public function test_nao_exclui_plano_com_associado_vinculado_nem_encerrado(): void
    {
        $plano = $this->plano();
        $a = $this->associado('FULANO');
        $a->planos()->attach($plano->id, ['data_inicio' => '2026-01-01', 'data_fim' => '2026-02-01', 'ativo' => false]);

        $this->get('/planos/index')->assertOk()->assertSee('1 associado vinculado')->assertDontSee('Excluir Plano');
        $this->delete("/planos/destroy/{$plano->id}")->assertRedirect(route('planos.index'))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'há 1 associado vinculado'));
        $this->assertModelExists($plano);
        $this->assertDatabaseCount('associado_plano', 1);

        $a->planos()->detach();
        $this->get('/planos/index')->assertSee('Excluir Plano');
        $this->delete("/planos/destroy/{$plano->id}")->assertSessionHas('success');
        $this->assertModelMissing($plano);
    }

    public function test_financeiro_vincula_e_encerra_o_plano_sem_abrir_o_cadastro(): void
    {
        $plano = $this->plano();
        $a = $this->associado('FULANO DE TAL');
        $this->associado('BELTRANO');

        $this->get(route('planos.associados.index', ['busca' => 'fulano']))->assertOk()->assertSee('FULANO DE TAL')->assertDontSee('BELTRANO')->assertSee('Vincular plano');
        $this->get(route('planos.associados.show', $a->id))->assertOk()->assertSee('Plano do associado');
        $this->post(route('associado.plano.store', $a->id), ['plano_id' => $plano->id, 'data_inicio' => now()->toDateString()])->assertSessionHas('success');
        $this->assertSame($plano->id, $a->fresh()->planoAtual()?->id);
        $this->get(route('planos.associados.index'))->assertSee('Ver ou trocar');
        $this->post(route('associado.plano.encerrar', [$a->id, \Illuminate\Support\Facades\DB::table('associado_plano')->value('id')]))->assertSessionHas('success');
        $this->assertNull($a->fresh()->planoAtual());

        // O restante do cadastro continua fechado para o Financeiro
        $this->get(route('associado.edit', $a->id))->assertRedirect(route('index'));
    }

    public function test_quem_e_de_uma_regional_so_vincula_plano_aos_associados_dela(): void
    {
        $plano = $this->plano();
        $minha = \App\Models\Regional::forceCreate(['nome' => 'Regional Teste A']);
        $outra = \App\Models\Regional::forceCreate(['nome' => 'Regional Teste B']);
        $daMinha = $this->associado('DA MINHA', $minha->id);
        $daOutra = $this->associado('DA OUTRA', $outra->id);

        foreach (['financeiro', 'moderador'] as $perfil) {
            $u = User::factory()->create();
            $u->forceFill(['regional_id' => $minha->id])->save();
            $u->assignRole($perfil);
            $dados = ['plano_id' => $plano->id, 'data_inicio' => now()->toDateString()];
            $this->actingAs($u)->post(route('associado.plano.store', $daOutra->id), $dados)->assertNotFound();
            $this->actingAs($u)->post(route('associado.plano.store', $daMinha->id), $dados)->assertSessionHas('success');
        }
        $this->assertNull(\App\Models\Associado::withoutGlobalScopes()->find($daOutra->id)->planoAtual());
    }

    public function test_associado_nao_vincula_plano(): void
    {
        $a = $this->associado('FULANO');
        $u = User::factory()->create(['associado_id' => $a->id]);
        $u->assignRole('associado');
        $this->actingAs($u)->post(route('associado.plano.store', $a->id), ['plano_id' => $this->plano()->id, 'data_inicio' => now()->toDateString()])->assertRedirect(route('index'));
        $this->assertDatabaseCount('associado_plano', 0);
    }
}
