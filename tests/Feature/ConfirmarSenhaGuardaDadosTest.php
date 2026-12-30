<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** 30/12/2026: ao criar um usuário da equipe, a confirmação de senha fazia perder os dados do formulário */
class ConfirmarSenhaGuardaDadosTest extends TestCase
{
    use RefreshDatabase;

    private const DADOS = ['nome' => 'Fulano de Tal Contador', 'email' => 'contador@exemplo.test', 'perfil' => 'contador', 'oab_uf' => 'RN', 'agenda' => '0'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $p = User::factory()->create(['password' => Hash::make('Senha@forte1')]);
        $p->assignRole('presidente');
        $p->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($p);
    }

    private function enviarFormulario(string $de)
    {
        return $this->from($de)->post(route('usuarios.criarEquipe'), self::DADOS);
    }

    private function confirmarSenha()
    {
        return $this->post('/user/confirm-password', ['password' => 'Senha@forte1']);
    }

    public function test_confirmar_senha_volta_com_o_formulario_preenchido(): void
    {
        // 1º clique: pede a senha e guarda os dados
        $this->enviarFormulario(route('usuarios.index'))->assertRedirect(route('password.confirm'));
        $this->assertNull(User::where('email', self::DADOS['email'])->first());

        // Confirma a senha: volta para a tela de usuários com os campos preenchidos e o aviso
        $this->confirmarSenha()->assertRedirect(route('usuarios.index'));
        $this->get(route('usuarios.index'))->assertOk()->assertSee(self::DADOS['email'])->assertSee('o usuário ainda não foi criado');

        // Os dados são devolvidos uma vez só
        $this->get(route('usuarios.index'))->assertOk()->assertDontSee(self::DADOS['email']);

        // 2º clique: cria
        $this->enviarFormulario(route('usuarios.index'))->assertSessionHas('success');
        $this->assertTrue(User::where('email', self::DADOS['email'])->firstOrFail()->hasRole('contador'));
    }

    public function test_outra_aba_aberta_nao_apaga_os_dados(): void
    {
        $this->enviarFormulario(route('usuarios.index'));
        // Enquanto a pessoa digita a senha, outra aba consulta as chamadas e outra tela é aberta
        $this->getJson(route('video.fila'));
        $this->get(route('dashboard'));
        $this->confirmarSenha();
        $this->getJson(route('video.fila'));

        $this->get(route('usuarios.index'))->assertSee(self::DADOS['email']);
    }

    public function test_volta_para_a_tela_com_filtros(): void
    {
        $this->enviarFormulario(url('/usuarios?perfil=contador&busca=jo%C3%A3o'));
        $this->confirmarSenha();
        $this->get('/usuarios?perfil=contador&busca=jo%C3%A3o')->assertSee(self::DADOS['email']);
    }

    public function test_dados_vencem_se_a_pessoa_desistir(): void
    {
        $this->enviarFormulario(route('usuarios.index'));
        $this->travel(16)->minutes();
        $this->confirmarSenha();
        $this->get(route('usuarios.index'))->assertOk()->assertDontSee(self::DADOS['email'])->assertSessionMissing('dados_antes_da_senha');
    }

    public function test_formulario_com_anexo_nao_quebra_e_pede_o_arquivo_de_novo(): void
    {
        $tela = route('transparencia.config.index');
        $this->from($tela)->post(route('transparencia.config.registrar'), [
            'descricao' => 'Mandato de teste', 'senha' => 'nao-guardar', 'ata' => UploadedFile::fake()->create('ata.pdf', 10, 'application/pdf'),
        ])->assertRedirect(route('password.confirm'));
        $this->assertSame(['descricao' => 'Mandato de teste'], session('dados_antes_da_senha')['input']);

        $this->confirmarSenha()->assertRedirect($tela);
        $this->get($tela)->assertOk()->assertSee('Mandato de teste')->assertSee('Anexe o arquivo de novo');
    }
}
