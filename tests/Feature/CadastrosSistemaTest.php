<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Opcoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CadastrosSistemaTest extends TestCase
{
    use RefreshDatabase;

    private function presidente(): User
    {
        foreach (['presidente', 'associado'] as $r) {
            Role::findOrCreate($r);
        }
        $u = User::factory()->create(['two_factor_confirmed_at' => now()]);
        $u->assignRole('presidente');

        return $u;
    }

    public function test_listas_vem_do_banco_e_tela_edita(): void
    {
        $this->assertSame('Pensionista', Opcoes::de('situacao_militar')['pensionista']);
        $this->assertContains('efetivo', Opcoes::comMarca('categoria_associado', 'vota'));

        $p = $this->presidente();
        $this->actingAs($p)->get(route('cadastros.index'))->assertOk()->assertSee('Cadastros do sistema')->assertSee('Motivos de desfiliação');

        $id = DB::table('listas_opcoes')->where('lista', 'situacao_militar')->where('chave', 'reserva')->value('id');
        $itens = DB::table('listas_opcoes')->where('lista', 'situacao_militar')->get()
            ->mapWithKeys(fn ($l) => [$l->id => ['rotulo' => $l->id === $id ? 'Reserva remunerada (RR)' : $l->rotulo, 'ordem' => $l->ordem, 'ativo' => 1]])->all();
        $this->actingAs($p)->post(route('cadastros.salvar', 'situacao_militar'), ['itens' => $itens, 'novo' => 'Agregado'])->assertRedirect();

        $this->assertSame('Reserva remunerada (RR)', DB::table('listas_opcoes')->where('id', $id)->value('rotulo'));
        $this->assertDatabaseHas('listas_opcoes', ['lista' => 'situacao_militar', 'chave' => 'agregado', 'rotulo' => 'Agregado']);
    }

    public function test_opcao_fixa_nao_desativa_e_lista_fechada_nao_aceita_nova(): void
    {
        $p = $this->presidente();
        $efetivo = DB::table('listas_opcoes')->where('lista', 'categoria_associado')->where('chave', 'efetivo')->first();
        $this->actingAs($p)->post(route('cadastros.salvar', 'categoria_associado'), ['itens' => [$efetivo->id => ['rotulo' => 'Efetivo', 'ordem' => 10, 'ativo' => 0, 'vota' => 1]]]);
        $this->assertSame(1, (int) DB::table('listas_opcoes')->where('id', $efetivo->id)->value('ativo'));

        $this->actingAs($p)->post(route('cadastros.salvar', 'cargo_conselho'), ['novo' => 'Inventado'])->assertStatus(422);

        // Motivo desativado some das opções
        $m = DB::table('listas_opcoes')->where('lista', 'motivo_desfiliacao')->where('chave', 'inadimplencia')->first();
        $this->actingAs($p)->post(route('cadastros.salvar', 'motivo_desfiliacao'), ['itens' => [$m->id => ['rotulo' => $m->rotulo, 'ordem' => $m->ordem, 'ativo' => 0]]]);
        $this->assertNotContains('Inadimplência', Opcoes::rotulos('motivo_desfiliacao'));
    }

    public function test_associado_nao_entra(): void
    {
        Role::findOrCreate('associado');
        $u = User::factory()->create();
        $u->assignRole('associado');
        $this->actingAs($u)->get(route('cadastros.index'))->assertRedirect();
    }
}
