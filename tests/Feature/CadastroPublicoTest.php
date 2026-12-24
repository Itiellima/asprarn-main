<?php

namespace Tests\Feature;

use App\Models\Aprovacao;
use App\Models\PedidoFiliacao;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CadastroPublicoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        // Webhooks do n8n (boas-vindas)
        Http::fake();
    }

    private function cadastrar()
    {
        return $this->post('/associado/store', [
            'nome' => 'Fulano de Tal',
            'cpf' => '529.982.247-25',
            'email' => 'fulano@exemplo.com',
        ]);
    }

    private function presidente(): User
    {
        $p = User::factory()->create();
        $p->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $p->assignRole('presidente');

        return $p;
    }

    public function test_filiacao_pelo_site_vira_pedido_e_so_entra_com_a_autorizacao_do_presidente(): void
    {
        $this->cadastrar()->assertRedirect(route('filiacao.recebida'));
        $this->get(route('filiacao.recebida'))->assertOk()->assertSee('Pedido de filiação recebido')->assertSee('fulano@exemplo.com');

        // Ainda não é associado nem tem login
        $this->assertDatabaseMissing('associados', ['nome' => 'Fulano de Tal']);
        $this->assertNull(User::where('email', 'fulano@exemplo.com')->first());
        $pedido = PedidoFiliacao::firstOrFail();
        $this->assertSame('pendente', $pedido->status);
        $this->assertSame('Fulano de Tal', $pedido->dados['nome']); // guardado criptografado
        $aprovacao = Aprovacao::where('tipo', 'associado_filiacao')->firstOrFail();

        // Outro pedido com o mesmo CPF enquanto este espera é recusado
        $this->post('/associado/store', ['nome' => 'Fulano de Tal', 'cpf' => '529.982.247-25', 'email' => 'outro@exemplo.com'])->assertSessionHas('error');

        // Presidente confere os dados e autoriza
        $pres = $this->presidente();
        $this->actingAs($pres)->get(route('aprovacoes.index'))->assertOk()->assertSee('Filiação de Fulano de Tal')->assertSee('Conferir os dados do pedido');
        $this->actingAs($pres)->get(route('filiacoes.show', $pedido))->assertOk()->assertSee('Fulano de Tal')->assertSee('Aguardando autorização');
        $this->actingAs($pres)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('aprovacoes.aprovar', $aprovacao))->assertSessionHas('success');

        $pedido->refresh();
        $this->assertSame('autorizado', $pedido->status);
        $this->assertNotNull($pedido->associado_id);
        $this->assertSame(Aprovacao::APROVADA, $aprovacao->fresh()->status);

        // Agora entra com e-mail + CPF e precisa trocar a senha
        auth()->logout();
        $this->post('/login', ['email' => 'fulano@exemplo.com', 'password' => '52998224725']);
        $this->assertAuthenticated();
        $this->assertTrue(User::where('email', 'fulano@exemplo.com')->first()->trocar_senha);
        $this->get('/dashboard')->assertRedirect(route('senha.trocar'));
    }

    public function test_pedido_recusado_nao_vira_associado(): void
    {
        $this->cadastrar();
        $aprovacao = Aprovacao::where('tipo', 'associado_filiacao')->firstOrFail();
        $this->actingAs($this->presidente())->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('aprovacoes.recusar', $aprovacao), ['motivo' => 'Não é policial militar'])->assertSessionHas('success');

        $this->assertSame('recusado', PedidoFiliacao::firstOrFail()->status);
        $this->assertDatabaseMissing('associados', ['nome' => 'Fulano de Tal']);
    }

    public function test_equipe_cadastra_direto_pelo_botao_novo_associado(): void
    {
        $mod = User::factory()->create();
        $mod->assignRole('moderador');
        $this->actingAs($mod)->get(route('associado.index'))->assertOk()->assertSee('Novo associado');
        $this->actingAs($mod)->post('/associado/store', ['nome' => 'Ciclano da Silva', 'cpf' => '111.444.777-35', 'email' => 'ciclano@exemplo.com'])->assertRedirect();

        $this->assertDatabaseHas('associados', ['nome' => 'Ciclano da Silva']);
        $this->assertSame(0, PedidoFiliacao::count());
    }

    public function test_login_normal_nao_mostra_o_aviso(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('Cadastro realizado com sucesso!');
    }
}
