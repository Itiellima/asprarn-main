<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Primeiro acesso do associado sem senha: CPF no usuário e na senha, troca obrigatória (25/12/2026) */
class PrimeiroAcessoPorCpfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_associado_sem_conta_entra_com_cpf_e_troca_a_senha(): void
    {
        $a = Associado::forceCreate(['nome' => 'SD PLANILHA ANTIGA', 'cpf' => '52998224725', 'dt_nasc' => '1985-03-10']);
        $this->get('/login')->assertSee('E-mail ou CPF')->assertSee('Primeiro acesso?');

        $this->post('/login', ['email' => '529.982.247-25', 'password' => 'errada'])->assertSessionHasErrors();
        $this->assertSame(0, User::count());

        // CPF certo leva à confirmação da data de nascimento; sem ela, nada de conta
        $this->post('/login', ['email' => '529.982.247-25', 'password' => '52998224725'])->assertRedirect(route('primeiro-acesso'));
        $this->assertSame(0, User::count());
        $this->get(route('primeiro-acesso'))->assertOk()->assertSee('data de nascimento')->assertDontSee('52998224725');
        $this->post(route('primeiro-acesso.confirmar'), ['nascimento' => '1985-03-11'])->assertSessionHasErrors('nascimento');
        $this->assertSame(0, User::count());
        $this->post(route('primeiro-acesso.confirmar'), ['nascimento' => '1985-03-10'])->assertRedirect(route('senha.trocar'));
        $u = User::where('associado_id', $a->id)->firstOrFail();
        $this->assertAuthenticatedAs($u);
        $this->assertTrue($u->trocar_senha);
        $this->assertTrue($u->hasRole('associado'));
        $this->assertStringEndsWith('@sem-email.asprarn.com.br', $u->email);
        $this->assertDatabaseHas('auditorias', ['evento' => 'acesso_criado']);

        $this->get('/dashboard')->assertRedirect(route('senha.trocar'));
        $this->get(route('senha.trocar'))->assertSee('Seu e-mail');
        $this->post(route('senha.trocar.salvar'), ['password' => '52998224725', 'password_confirmation' => '52998224725'])->assertSessionHasErrors('password');
        $this->post(route('senha.trocar.salvar'), ['email' => 'sd@exemplo.com', 'password' => 'NovaSenha@2027', 'password_confirmation' => 'NovaSenha@2027'])->assertRedirect(route('dashboard'));
        $u->refresh();
        $this->assertFalse($u->trocar_senha);
        $this->assertSame('sd@exemplo.com', $u->email);

        // Depois disso: entra com o CPF ou com o e-mail, só com a senha nova
        auth()->logout();
        $this->post('/login', ['email' => '52998224725', 'password' => '52998224725'])->assertSessionHasErrors();
        $this->post('/login', ['email' => '529.982.247-25', 'password' => 'NovaSenha@2027'])->assertRedirect();
        $this->assertAuthenticatedAs($u);
    }

    public function test_ficha_sem_data_de_nascimento_pede_para_falar_com_a_aspra(): void
    {
        Associado::forceCreate(['nome' => 'SEM DATA', 'cpf' => '52998224725']);
        $this->post('/login', ['email' => '52998224725', 'password' => '52998224725'])->assertRedirect(route('primeiro-acesso'));
        $this->get(route('primeiro-acesso'))->assertSee('sem a data de nascimento');
        $this->post(route('primeiro-acesso.confirmar'), ['nascimento' => '1990-01-01'])->assertSessionHasErrors();
        $this->assertSame(0, User::count());
    }

    public function test_ficha_com_data_zerada_da_carga_antiga_vale_como_sem_data(): void
    {
        $a = Associado::forceCreate(['nome' => 'DATA ZERADA', 'cpf' => '52998224725']);
        \Illuminate\Support\Facades\DB::table('associados')->where('id', $a->id)->update(['dt_nasc' => '0000-00-00']);
        $this->post('/login', ['email' => '52998224725', 'password' => '52998224725'])->assertRedirect(route('primeiro-acesso'));
        $this->get(route('primeiro-acesso'))->assertSee('sem a data de nascimento');
        $this->post(route('primeiro-acesso.confirmar'), ['nascimento' => '1990-01-01'])->assertSessionHasErrors(['nascimento' => 'A sua ficha na ASPRA está sem a data de nascimento. Fale com a ASPRA pelo WhatsApp ou na sede.']);
        $this->assertSame(0, User::count());
    }

    public function test_desfiliado_e_cpf_desconhecido_nao_entram(): void
    {
        Associado::forceCreate(['nome' => 'EX ASSOCIADO', 'cpf' => '52998224725', 'desfiliado_em' => now()->subYear()]);
        $this->post('/login', ['email' => '52998224725', 'password' => '52998224725'])->assertSessionHasErrors();
        $this->post('/login', ['email' => '11144477735', 'password' => '11144477735'])->assertSessionHasErrors();
        $this->assertSame(0, User::count());
    }

    public function test_ficha_com_email_valido_usa_esse_email_como_login(): void
    {
        $a = Associado::forceCreate(['nome' => 'CB COM EMAIL', 'cpf' => '52998224725', 'dt_nasc' => '1990-01-01']);
        $a->contato()->create(['email' => 'Cabo@Exemplo.com']);
        $this->post('/login', ['email' => '52998224725', 'password' => '52998224725']);
        $this->post(route('primeiro-acesso.confirmar'), ['nascimento' => '1990-01-01']);
        $this->assertSame('cabo@exemplo.com', User::firstOrFail()->email);
    }
}
