<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\Auditoria;
use App\Models\SessaoAcesso;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class AuditoriaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Admin Auditor']);
        $this->admin->assignRole('admin');
    }

    public function test_registra_criacao_alteracao_e_exclusao_com_antes_e_depois(): void
    {
        $this->actingAs($this->admin);

        $associado = Associado::forceCreate(['nome' => 'Fulano de Tal', 'cpf' => '52998224725', 'opm' => '1º BPM']);
        $associado->update(['opm' => '2º BPM']);
        $associado->delete();

        $registros = Auditoria::where('recurso_tipo', 'Associado')->where('recurso_id', $associado->id)->orderBy('id')->get();

        $this->assertSame(['criado', 'alterado', 'excluido'], $registros->pluck('evento')->all());

        $alteracao = $registros[1];
        $this->assertSame(['opm' => '1º BPM'], $alteracao->antes);
        $this->assertSame(['opm' => '2º BPM'], $alteracao->depois);
        $this->assertSame($this->admin->id, $alteracao->user_id);
        $this->assertSame('Admin Auditor', $alteracao->user_nome);
        // A descrição mostra o CPF mascarado
        $this->assertStringContainsString('***.982.247-**', $alteracao->recurso_descricao);
    }

    public function test_nao_guarda_senha_nem_segredos(): void
    {
        $this->actingAs($this->admin);

        $usuario = User::factory()->create();
        $usuario->forceFill(['password' => 'nova-senha-secreta'])->save();

        $registros = Auditoria::where('recurso_tipo', 'User')->where('recurso_id', $usuario->id)->get();

        foreach ($registros as $registro) {
            $this->assertArrayNotHasKey('password', $registro->antes ?? []);
            $this->assertArrayNotHasKey('password', $registro->depois ?? []);
            $this->assertArrayNotHasKey('remember_token', $registro->depois ?? []);
        }

        // Troca só de senha não gera registro de alteração
        $this->assertFalse($registros->contains('evento', 'alterado'));
    }

    public function test_registro_de_auditoria_nao_pode_ser_alterado_nem_apagado(): void
    {
        $this->actingAs($this->admin);
        Associado::forceCreate(['nome' => 'Beltrano', 'cpf' => '11144477735']);
        $registro = Auditoria::firstOrFail();

        try {
            $registro->update(['evento' => 'outro']);
            $this->fail('Deveria impedir a alteração');
        } catch (LogicException) {
        }

        try {
            $registro->delete();
            $this->fail('Deveria impedir a exclusão');
        } catch (LogicException) {
        }

        $this->assertDatabaseHas('auditorias', ['id' => $registro->id, 'evento' => 'criado']);
    }

    public function test_login_e_logout_abrem_e_fecham_a_sessao_de_acesso(): void
    {
        $usuario = User::factory()->create(['email' => 'pessoa@aspra.test', 'password' => 'senha-forte-123']);
        $usuario->assignRole('moderador');

        $this->post('/login', ['email' => 'pessoa@aspra.test', 'password' => 'senha-forte-123'])->assertRedirect();
        $this->assertAuthenticatedAs($usuario);

        $sessao = SessaoAcesso::where('user_id', $usuario->id)->firstOrFail();
        $this->assertNull($sessao->saiu_em);
        $this->assertTrue(Auditoria::where('evento', 'login')->where('user_id', $usuario->id)->exists());

        $this->post('/logout');

        $sessao->refresh();
        $this->assertNotNull($sessao->saiu_em);
        $this->assertSame('logout', $sessao->motivo_saida);
        $this->assertTrue(Auditoria::where('evento', 'logout')->where('user_id', $usuario->id)->exists());
    }

    public function test_tentativa_de_login_errada_fica_registrada_sem_a_senha(): void
    {
        User::factory()->create(['email' => 'pessoa@aspra.test']);

        $this->post('/login', ['email' => 'pessoa@aspra.test', 'password' => 'errada']);

        $falha = Auditoria::where('evento', 'login_falhou')->firstOrFail();
        $this->assertSame('pessoa@aspra.test', $falha->recurso_descricao);
        $this->assertStringNotContainsString('errada', json_encode($falha->toArray()));
    }

    public function test_paginas_contam_tempo_de_uso(): void
    {
        $sessao = SessaoAcesso::create([
            'user_id' => $this->admin->id,
            'entrou_em' => now()->subMinutes(42),
            'ultima_atividade_em' => now()->subMinutes(42),
        ]);

        $this->actingAs($this->admin)
            ->withSession(['sessao_acesso_id' => $sessao->id])
            ->get('/auditoria')
            ->assertOk();

        $sessao->refresh();
        $this->assertSame(1, $sessao->paginas);
        $this->assertTrue($sessao->ultima_atividade_em->greaterThan(now()->subMinute()));
        $this->assertSame('42min', $sessao->duracaoDescricao());
    }

    public function test_telas_de_auditoria_e_acessos_para_admin(): void
    {
        $this->actingAs($this->admin);
        $associado = Associado::forceCreate(['nome' => 'Ciclano Auditado', 'cpf' => '52998224725']);
        $associado->update(['opm' => 'CPRE']);

        $this->get('/auditoria')->assertOk()->assertSee('Ciclano Auditado')->assertSee('Alterou');
        $this->get('/auditoria?evento=excluido')->assertOk()->assertDontSee('Ciclano Auditado');

        $registro = Auditoria::where('evento', 'alterado')->firstOrFail();
        $this->get("/auditoria/{$registro->id}")->assertOk()->assertSee('CPRE')->assertSee('Histórico deste registro');

        $this->get('/auditoria/acessos')->assertOk()->assertSee('Tempo de uso no período');

        $this->get('/auditoria/exportar')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertTrue(Auditoria::where('evento', 'exportou')->exists());
    }

    public function test_moderador_e_financeiro_nao_acessam_a_auditoria(): void
    {
        foreach (['moderador', 'financeiro', 'associado'] as $perfil) {
            $usuario = User::factory()->create();
            $usuario->assignRole($perfil);

            $this->actingAs($usuario)->get('/auditoria')->assertRedirect(route('index'));
            $this->actingAs($usuario)->get('/auditoria/acessos')->assertRedirect(route('index'));
        }
    }
}
