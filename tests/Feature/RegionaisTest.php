<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\Regional;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegionaisTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Regional $caico;
    private Regional $mossoro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');

        // A migração já cria Sede, Caicó, Mossoró e Nova Cruz
        $this->caico = Regional::where('nome', 'Regional Caicó')->firstOrFail();
        $this->mossoro = Regional::where('nome', 'Regional Mossoró')->firstOrFail();
    }

    private function associado(string $nome, string $cpf, ?Regional $regional): Associado
    {
        return Associado::forceCreate(['nome' => $nome, 'cpf' => $cpf, 'regional_id' => $regional?->id]);
    }

    public function test_regionais_da_aspra_ja_vem_cadastradas(): void
    {
        $this->assertSame(
            ['Regional Caicó', 'Regional Mossoró', 'Regional Nova Cruz', 'Sede'],
            Regional::orderBy('nome')->pluck('nome')->all()
        );
        $this->assertTrue(Regional::where('nome', 'Sede')->value('matriz'));
    }

    public function test_usuario_de_regional_so_ve_associados_da_propria_regional(): void
    {
        $this->associado('Associado de Caicó', '52998224725', $this->caico);
        $this->associado('Associado de Mossoró', '11144477735', $this->mossoro);

        $moderadorCaico = User::factory()->create(['regional_id' => $this->caico->id]);
        $moderadorCaico->assignRole('moderador');

        $this->actingAs($moderadorCaico)->get('/associado')
            ->assertOk()
            ->assertSee('Associado de Caicó')
            ->assertDontSee('Associado de Mossoró');

        // Nem abrindo a ficha pelo endereço
        $outro = Associado::withoutGlobalScope('regional')->where('nome', 'Associado de Mossoró')->first();
        $this->actingAs($moderadorCaico)->get("/associado/show/{$outro->id}")->assertNotFound();
    }

    public function test_equipe_ligada_a_regional_sede_ve_todas(): void
    {
        $this->associado('Associado de Caicó', '52998224725', $this->caico);
        $this->associado('Associado sem regional', '11144477735', null);

        $sede = Regional::where('matriz', true)->firstOrFail();
        $moderador = User::factory()->create(['regional_id' => $sede->id]);
        $moderador->assignRole('moderador');

        $this->assertNull($moderador->regionalRestrita());
        $this->actingAs($moderador)->get('/associado')->assertOk()
            ->assertSee('Associado de Caicó')->assertSee('Associado sem regional');
    }

    public function test_associado_ligado_a_regional_ainda_ve_o_proprio_cadastro(): void
    {
        // Caso real: usuário associado ligado à Sede, cadastro sem regional -> dava 403 no painel
        $cadastro = $this->associado('Viviane Teste', '52998224725', null);
        $socio = User::factory()->create(['regional_id' => $this->caico->id, 'associado_id' => $cadastro->id]);
        $socio->assignRole('associado');

        $this->assertNull($socio->regionalRestrita()); // associado não é filtrado por regional
        $this->actingAs($socio)->get('/dashboard')->assertOk();

        // Mesmo se o usuário também for da equipe de uma regional, o próprio cadastro aparece
        $socio->assignRole('moderador');
        $this->actingAs($socio->fresh());
        $this->assertSame($cadastro->id, $socio->fresh()->associado?->id);
    }

    public function test_sede_admin_e_presidente_veem_todas(): void
    {
        $this->associado('Associado de Caicó', '52998224725', $this->caico);
        $this->associado('Associado de Mossoró', '11144477735', $this->mossoro);

        $moderadorSede = User::factory()->create();
        $moderadorSede->assignRole('moderador');

        // Admin com regional no cadastro continua vendo todas
        $adminComRegional = User::factory()->create(['regional_id' => $this->caico->id]);
        $adminComRegional->assignRole('admin');

        foreach ([$moderadorSede, $adminComRegional, $this->admin] as $usuario) {
            $this->actingAs($usuario)->get('/associado')
                ->assertOk()
                ->assertSee('Associado de Caicó')
                ->assertSee('Associado de Mossoró');
        }
    }

    public function test_filtro_por_regional_na_lista_de_associados(): void
    {
        $this->associado('Associado de Caicó', '52998224725', $this->caico);
        $this->associado('Sem Regional Nenhuma', '11144477735', null);

        $this->actingAs($this->admin)->get('/associado?regional=' . $this->caico->id)
            ->assertSee('Associado de Caicó')->assertDontSee('Sem Regional Nenhuma');

        $this->actingAs($this->admin)->get('/associado?regional=sem')
            ->assertSee('Sem Regional Nenhuma')->assertDontSee('Associado de Caicó');
    }

    public function test_cadastra_edita_e_apaga_regional_vazia(): void
    {
        $this->actingAs($this->admin)->post('/regionais', [
            'nome' => 'Regional Pau dos Ferros', 'sigla' => 'RPF', 'cidade' => 'Pau dos Ferros', 'ativo' => '1',
        ])->assertRedirect(route('regionais.index'));

        $nova = Regional::where('nome', 'Regional Pau dos Ferros')->firstOrFail();
        $this->assertTrue($nova->ativo);

        $this->actingAs($this->admin)->put("/regionais/{$nova->id}", ['nome' => 'Regional Alto Oeste', 'ativo' => '0'])
            ->assertRedirect(route('regionais.index'));
        $this->assertFalse($nova->fresh()->ativo);

        $this->actingAs($this->admin)->delete("/regionais/{$nova->id}");
        $this->assertModelMissing($nova);
    }

    public function test_nao_apaga_regional_com_associados_nem_a_sede(): void
    {
        $this->associado('Associado de Caicó', '52998224725', $this->caico);
        $sede = Regional::where('matriz', true)->first();

        $this->actingAs($this->admin)->delete("/regionais/{$this->caico->id}")->assertSessionHas('error');
        $this->actingAs($this->admin)->delete("/regionais/{$sede->id}")->assertSessionHas('error');

        $this->assertModelExists($this->caico);
        $this->assertModelExists($sede);
    }

    public function test_moderador_nao_gerencia_regionais(): void
    {
        $moderador = User::factory()->create();
        $moderador->assignRole('moderador');

        $this->actingAs($moderador)->get('/regionais')->assertRedirect(route('index'));
        $this->actingAs($moderador)->post('/regionais', ['nome' => 'X'])->assertRedirect(route('index'));
        $this->assertDatabaseMissing('regionais', ['nome' => 'X']);
    }

    public function test_tela_de_regionais_mostra_contagens(): void
    {
        $this->associado('Associado de Caicó', '52998224725', $this->caico);

        $this->actingAs($this->admin)->get('/regionais')
            ->assertOk()
            ->assertSee('Regional Caicó')
            ->assertSee('Regional Nova Cruz');
    }

    public function test_associado_cadastrado_por_usuario_de_regional_fica_na_regional_dele(): void
    {
        \Illuminate\Support\Facades\Http::fake();

        $moderadorCaico = User::factory()->create(['regional_id' => $this->caico->id]);
        $moderadorCaico->assignRole('moderador');

        $this->actingAs($moderadorCaico)->post('/associado/store', [
            'nome' => 'Novo de Caicó',
            'cpf' => '529.982.247-25',
            'email' => 'novo.caico@exemplo.com',
        ])->assertRedirect();

        $novo = Associado::withoutGlobalScope('regional')->where('nome', 'Novo de Caicó')->firstOrFail();
        $this->assertSame($this->caico->id, $novo->regional_id);

        // E ele continua enxergando quem acabou de cadastrar
        $this->actingAs($moderadorCaico)->get("/associado/show/{$novo->id}")->assertOk();
    }
}
