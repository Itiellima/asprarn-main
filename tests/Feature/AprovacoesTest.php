<?php

namespace Tests\Feature;

use App\Models\Aprovacao;
use App\Models\Associado;
use App\Models\Auditoria;
use App\Models\Regional;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AprovacoesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $presidente;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->create(['name' => 'Secretário Admin']);
        $this->admin->assignRole('admin');

        // Presidente com a verificação em duas etapas ativa
        $this->presidente = User::factory()->create(['name' => 'Presidente da ASPRA']);
        $this->presidente->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $this->presidente->assignRole('presidente');
    }

    private function comoPresidente(): static
    {
        // Senha já confirmada (o middleware password.confirm pede a cada 15 min)
        return $this->actingAs($this->presidente)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_admin_muda_perfil_e_vira_pedido_pendente(): void
    {
        $usuario = User::factory()->create(['name' => 'Fulano Usuário']);
        $usuario->assignRole('associado');

        $this->actingAs($this->admin)
            ->post("/usuarios/{$usuario->id}/role", ['roles' => ['moderador']])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Pedido enviado ao presidente'));

        // Ainda não mudou
        $this->assertTrue($usuario->fresh()->hasRole('associado'));
        $this->assertFalse($usuario->fresh()->hasRole('moderador'));

        $pedido = Aprovacao::firstOrFail();
        $this->assertSame('pendente', $pedido->status);
        $this->assertSame('usuario_perfis', $pedido->tipo);
        $this->assertSame($this->admin->id, $pedido->solicitado_por);
    }

    public function test_presidente_autoriza_e_a_acao_e_executada(): void
    {
        $usuario = User::factory()->create();
        $usuario->assignRole('associado');

        $this->actingAs($this->admin)->post("/usuarios/{$usuario->id}/role", ['roles' => ['moderador']]);
        $pedido = Aprovacao::firstOrFail();

        $this->comoPresidente()->post("/aprovacoes/{$pedido->id}/aprovar", ['motivo' => 'Novo secretário'])
            ->assertSessionHas('success');

        $this->assertTrue($usuario->fresh()->hasRole('moderador'));
        $this->assertFalse($usuario->fresh()->hasRole('associado'));

        $pedido->refresh();
        $this->assertSame('aprovada', $pedido->status);
        $this->assertSame($this->presidente->id, $pedido->decidido_por);

        $this->assertTrue(Auditoria::where('evento', 'aprovacao_aprovada')->exists());
        $mudanca = Auditoria::where('evento', 'perfis_alterados')->firstOrFail();
        $this->assertSame(['perfis' => 'associado'], $mudanca->antes);
        $this->assertSame(['perfis' => 'moderador'], $mudanca->depois);
    }

    public function test_autorizar_exige_confirmar_a_senha(): void
    {
        $usuario = User::factory()->create();
        $this->actingAs($this->admin)->post("/usuarios/{$usuario->id}/role", ['roles' => ['moderador']]);
        $pedido = Aprovacao::firstOrFail();

        $this->actingAs($this->presidente)->post("/aprovacoes/{$pedido->id}/aprovar")
            ->assertRedirect(route('password.confirm'));

        $this->assertSame('pendente', $pedido->fresh()->status);
    }

    public function test_presidente_recusa_com_motivo(): void
    {
        $usuario = User::factory()->create();
        $this->actingAs($this->admin)->delete("/usuarios/{$usuario->id}");
        $pedido = Aprovacao::firstOrFail();

        $this->comoPresidente()->post("/aprovacoes/{$pedido->id}/recusar", [])->assertSessionHasErrors('motivo');
        $this->comoPresidente()->post("/aprovacoes/{$pedido->id}/recusar", ['motivo' => 'Ainda trabalha aqui']);

        $this->assertSame('recusada', $pedido->fresh()->status);
        $this->assertModelExists($usuario);
    }

    public function test_somente_o_presidente_decide(): void
    {
        $usuario = User::factory()->create();
        $this->actingAs($this->admin)->delete("/usuarios/{$usuario->id}");
        $pedido = Aprovacao::firstOrFail();

        $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])
            ->post("/aprovacoes/{$pedido->id}/aprovar")
            ->assertRedirect(route('index'));

        $this->assertSame('pendente', $pedido->fresh()->status);
        $this->assertModelExists($usuario);
    }

    public function test_presidente_executa_direto_sem_pedido(): void
    {
        $usuario = User::factory()->create();
        $caico = Regional::where('nome', 'Regional Caicó')->first();

        $this->comoPresidente()->post("/usuarios/{$usuario->id}/regional", ['regional_id' => $caico->id])
            ->assertSessionHas('success', fn ($m) => str_starts_with($m, 'Feito'));

        $this->assertSame($caico->id, $usuario->fresh()->regional_id);
        $this->assertSame(0, Aprovacao::count());
    }

    public function test_sem_presidente_cadastrado_funciona_como_antes(): void
    {
        $this->presidente->removeRole('presidente');
        $usuario = User::factory()->create();

        $this->actingAs($this->admin)->delete("/usuarios/{$usuario->id}")->assertSessionHas('success');

        $this->assertModelMissing($usuario);
        $this->assertSame(0, Aprovacao::count());
    }

    public function test_apagar_associado_pede_autorizacao(): void
    {
        $associado = Associado::forceCreate(['nome' => 'Associado a Apagar', 'cpf' => '52998224725']);

        $this->actingAs($this->admin)->delete("/associado/delete/{$associado->id}")->assertSessionHas('success');
        $this->assertModelExists($associado);

        $pedido = Aprovacao::where('tipo', 'associado_exclusao')->firstOrFail();
        $this->comoPresidente()->post("/aprovacoes/{$pedido->id}/aprovar");

        $this->assertModelMissing($associado);
        $this->assertTrue(Auditoria::where('evento', 'excluido')->where('recurso_tipo', 'Associado')->exists());
    }

    public function test_nao_duplica_pedido_pendente(): void
    {
        $usuario = User::factory()->create();

        $this->actingAs($this->admin)->delete("/usuarios/{$usuario->id}");
        $this->actingAs($this->admin)->delete("/usuarios/{$usuario->id}")
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Já existe um pedido'));

        $this->assertSame(1, Aprovacao::count());
    }

    public function test_pedido_impossivel_nem_chega_ao_presidente(): void
    {
        // Único admin perdendo o perfil
        $this->actingAs($this->admin)->post("/usuarios/{$this->admin->id}/role", ['roles' => []])
            ->assertSessionHas('error');

        $this->assertSame(0, Aprovacao::count());
    }

    public function test_quem_pediu_pode_cancelar(): void
    {
        $usuario = User::factory()->create();
        $this->actingAs($this->admin)->delete("/usuarios/{$usuario->id}");
        $pedido = Aprovacao::firstOrFail();

        $outroAdmin = User::factory()->create();
        $outroAdmin->assignRole('admin');
        $this->actingAs($outroAdmin)->post("/aprovacoes/{$pedido->id}/cancelar")->assertSessionHas('error');

        $this->actingAs($this->admin)->post("/aprovacoes/{$pedido->id}/cancelar")->assertSessionHas('success');
        $this->assertSame('cancelada', $pedido->fresh()->status);
    }

    public function test_alvo_apagado_marca_o_pedido_como_falhou(): void
    {
        $usuario = User::factory()->create();
        $this->actingAs($this->admin)->post("/usuarios/{$usuario->id}/role", ['roles' => ['moderador']]);
        $pedido = Aprovacao::firstOrFail();

        $usuario->delete();

        $this->comoPresidente()->post("/aprovacoes/{$pedido->id}/aprovar")->assertSessionHas('error');
        $this->assertSame('falhou', $pedido->fresh()->status);
    }

    public function test_tela_de_autorizacoes(): void
    {
        $usuario = User::factory()->create(['name' => 'Alvo do Pedido']);
        $this->actingAs($this->admin)->delete("/usuarios/{$usuario->id}");

        $this->comoPresidente()->get('/aprovacoes')->assertOk()->assertSee('Alvo do Pedido')->assertSee('Autorizar');
        $this->actingAs($this->admin)->get('/aprovacoes')->assertOk()->assertSee('Alvo do Pedido')->assertSee('Cancelar pedido');
    }

    public function test_presidente_sem_dois_fatores_e_levado_ao_perfil(): void
    {
        $semDoisFatores = User::factory()->create();
        $semDoisFatores->assignRole('presidente');

        $this->actingAs($semDoisFatores)->get('/aprovacoes')->assertRedirect(route('profile.show'));
        $this->actingAs($semDoisFatores)->get('/user/profile')
            ->assertOk()
            ->assertSee('Ative a verificação em duas etapas')
            ->assertDontSee('Continuar para o painel')
            // Links das lojas para instalar o aplicativo autenticador
            ->assertSee('com.google.android.apps.authenticator2', false)
            ->assertSee('apps.apple.com/app/microsoft-authenticator', false);
    }

    public function test_perfil_do_presidente_com_dois_fatores_libera_o_painel(): void
    {
        $this->actingAs($this->presidente)->get('/user/profile')
            ->assertOk()
            ->assertSee('Verificação em duas etapas ativada')
            ->assertSee('Continuar para o painel')
            ->assertSee('Voltar ao painel')
            ->assertDontSee('Ainda não tem o aplicativo?');
    }

    public function test_perfil_tem_botao_para_voltar_ao_painel(): void
    {
        $this->actingAs($this->admin)->get('/user/profile')
            ->assertOk()
            ->assertSee('Voltar ao painel')
            ->assertSee(route('dashboard'), false)
            ->assertDontSee('Ative a verificação em duas etapas');
    }

    /** Estatuto, art. 14, §5º: o Presidente do Conselho Deliberativo tem autonomia e decide sozinho */
    private function presidenteDeliberativo(): User
    {
        $u = User::factory()->create(['name' => 'Presidente do Conselho Deliberativo']);
        $u->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $u->assignRole('presidente_deliberativo');

        return $u;
    }

    public function test_presidente_do_conselho_deliberativo_autoriza_sozinho(): void
    {
        $cd = $this->presidenteDeliberativo();
        $usuario = User::factory()->create();
        $usuario->assignRole('associado');

        $this->actingAs($this->admin)->post("/usuarios/{$usuario->id}/role", ['roles' => ['moderador']]);
        $pedido = Aprovacao::firstOrFail();

        $this->actingAs($cd)->withSession(['auth.password_confirmed_at' => time()])
            ->post("/aprovacoes/{$pedido->id}/aprovar", ['motivo' => 'Autorizado'])
            ->assertSessionHas('success');

        $this->assertSame('aprovada', $pedido->fresh()->status);
        $this->assertTrue($usuario->fresh()->hasRole('moderador'));
    }

    public function test_presidente_do_conselho_deliberativo_executa_direto(): void
    {
        $cd = $this->presidenteDeliberativo();
        $usuario = User::factory()->create();
        $caico = Regional::where('nome', 'Regional Caicó')->first();

        $this->actingAs($cd)->withSession(['auth.password_confirmed_at' => time()])
            ->post("/usuarios/{$usuario->id}/regional", ['regional_id' => $caico->id])
            ->assertSessionHas('success', fn ($m) => str_starts_with($m, 'Feito'));

        $this->assertSame($caico->id, $usuario->fresh()->regional_id);
        $this->assertSame(0, Aprovacao::count());

        // E movimenta o financeiro sozinho
        $this->actingAs($cd)->get('/financeiro')->assertOk();
    }

    public function test_so_presidente_do_conselho_deliberativo_tambem_ativa_o_controle(): void
    {
        $this->presidente->removeRole('presidente');
        $this->presidenteDeliberativo();
        $usuario = User::factory()->create();

        $this->actingAs($this->admin)->delete("/usuarios/{$usuario->id}")
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Pedido'));
        $this->assertModelExists($usuario);
    }

    public function test_presidente_do_conselho_deliberativo_precisa_de_dois_fatores(): void
    {
        $u = User::factory()->create();
        $u->assignRole('presidente_deliberativo');

        $this->actingAs($u)->get('/aprovacoes')->assertRedirect(route('profile.show'));
    }

    public function test_cargo_no_conselho_fiscal_e_autorizado_pelo_presidente_do_cf_ou_do_conselho_deliberativo(): void
    {
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'conselho_fiscal']);
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'presidente_deliberativo']);
        $conselheiro = User::factory()->create(['name' => 'Conselheiro Efetivo']);
        $conselheiro->assignRole('conselho_fiscal');
        $conselheiro->forceFill(['conselho_cargo' => 'efetivo'])->save();

        $presCd = User::factory()->create(['name' => 'Presidente do CD']);
        $presCd->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $presCd->assignRole('presidente_deliberativo');

        // Sem presidente do CF: o pedido vai ao Presidente do Conselho Deliberativo (nem o Presidente Executivo muda direto)
        $this->comoPresidente()->post("/usuarios/{$conselheiro->id}/conselho-cargo", ['conselho_cargo' => 'presidente'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Pedido enviado ao Presidente do Conselho Deliberativo'));
        $pedido = Aprovacao::where('tipo', 'usuario_conselho_cargo')->firstOrFail();

        // O Presidente Executivo não decide este tipo
        $this->comoPresidente()->post("/aprovacoes/{$pedido->id}/aprovar")
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Presidente do Conselho Fiscal'));
        $this->actingAs($presCd)->withSession(['auth.password_confirmed_at' => time()])
            ->post("/aprovacoes/{$pedido->id}/aprovar")->assertSessionHas('success');
        $this->assertSame('presidente', $conselheiro->fresh()->conselho_cargo);

        // Agora há presidente do CF: ele é quem autoriza, e não o Presidente do CD
        $outro = User::factory()->create();
        $outro->assignRole('conselho_fiscal');
        $outro->forceFill(['conselho_cargo' => 'suplente'])->save();

        $this->actingAs($this->admin)->post("/usuarios/{$outro->id}/conselho-cargo", ['conselho_cargo' => 'efetivo'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Pedido enviado ao Presidente do Conselho Fiscal'));
        $pedido2 = Aprovacao::where('tipo', 'usuario_conselho_cargo')->latest('id')->firstOrFail();
        $this->actingAs($presCd)->withSession(['auth.password_confirmed_at' => time()])
            ->post("/aprovacoes/{$pedido2->id}/aprovar")->assertSessionHas('error');
        $conselheiro->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($conselheiro)->withSession(['auth.password_confirmed_at' => time()])
            ->post("/aprovacoes/{$pedido2->id}/aprovar")->assertSessionHas('success');
        $this->assertSame('efetivo', $outro->fresh()->conselho_cargo);

        // Dois presidentes do CF não pode
        $this->actingAs($conselheiro)->post("/usuarios/{$outro->id}/conselho-cargo", ['conselho_cargo' => 'presidente'])
            ->assertStatus(302);
        $this->assertSame('efetivo', $outro->fresh()->conselho_cargo);
    }
}
