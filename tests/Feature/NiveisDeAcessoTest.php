<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\DiretoriaFuncao;
use App\Models\DiretoriaMembro;
use App\Models\ProtocoloProcesso;
use App\Models\ProtocoloTipo;
use App\Models\ProtocoloUnidade;
use App\Models\User;
use App\Services\Protocolo\SetoresPorCargoService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Níveis de acesso por setor e acesso que acompanha o cargo (25/12/2026) */
class NiveisDeAcessoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_setores_do_estatuto_existem(): void
    {
        foreach (['PRES', 'VICE', 'SEC', 'DADM', 'FIN', 'DSOC', 'DRP', 'DEGRP', 'ASSIMP', 'ASSADM', 'JUR', 'CF', 'CD'] as $s) {
            $this->assertTrue(ProtocoloUnidade::where('sigla', $s)->exists(), $s);
        }
        $this->assertSame('Departamento Jurídico', ProtocoloUnidade::where('sigla', 'JUR')->value('nome'));
    }

    public function test_diretor_entra_no_setor_pelo_cargo_ve_so_o_seu_e_sai_no_fim_do_mandato(): void
    {
        $drp = ProtocoloUnidade::where('sigla', 'DRP')->firstOrFail();
        $fin = ProtocoloUnidade::where('sigla', 'FIN')->firstOrFail();
        $funcao = DiretoriaFuncao::forceCreate(['nome' => 'Diretor de Relações Públicas', 'descricao' => '-', 'status' => 'ativo']);
        $drp->update(['cargos' => [$funcao->id]]);

        $a = Associado::forceCreate(['nome' => 'DIRETOR RP', 'cpf' => '11144477735']);
        $u = User::factory()->create(['associado_id' => $a->id, 'two_factor_confirmed_at' => now()]);
        $u->assignRole('associado');
        $diretoria = \App\Models\Diretoria::forceCreate(['nome' => 'Diretoria Executiva', 'sigla' => 'DIREX', 'status' => 'ativo']);
        $m = DiretoriaMembro::forceCreate(['diretoria_id' => $diretoria->id, 'associado_id' => $a->id, 'diretoria_funcoes_id' => $funcao->id, 'ativo' => true,
            'inicio_mandato' => now()->subYear()->toDateString(), 'fim_mandato' => now()->addYear()->toDateString()]);

        $u->refresh();
        $this->assertTrue($u->unidadesProtocolo()->whereKey($drp->id)->exists());
        $this->assertTrue($u->hasRole('membro_setor'));
        $this->assertTrue((bool) DB::table('protocolo_unidade_user')->where('user_id', $u->id)->value('por_cargo'));

        // Processo da Financeira: o diretor de RP não vê; processo que passou pela DRP: vê
        $tes = User::factory()->create();
        $tes->assignRole('financeiro');
        $fin->usuarios()->attach($tes->id);
        $tipo = ProtocoloTipo::where('nome', 'Comunicação interna')->firstOrFail();
        $this->actingAs($tes)->post('/protocolo', ['tipo_id' => $tipo->id, 'assunto' => 'Pagamento fornecedor', 'nivel_acesso' => 'publico']);
        $pFin = ProtocoloProcesso::latest('id')->firstOrFail();
        $this->actingAs($u)->get(route('protocolo.show', $pFin))->assertForbidden();
        $this->actingAs($u)->get('/protocolo')->assertOk()->assertDontSee('Pagamento fornecedor');

        // Fim do mandato: sai do setor e perde o perfil
        $m->update(['fim_mandato' => now()->subDay()->toDateString()]);
        $u->refresh();
        $this->assertFalse($u->unidadesProtocolo()->whereKey($drp->id)->exists());
        $this->assertFalse($u->hasRole('membro_setor'));
        $this->assertDatabaseHas('auditorias', ['evento' => 'setor_removido', 'recurso_id' => $u->id]);
    }

    public function test_so_as_duas_presidencias_veem_tudo_e_admin_nao_ve_documentos(): void
    {
        $fin = ProtocoloUnidade::where('sigla', 'FIN')->firstOrFail();
        $tes = User::factory()->create();
        $tes->assignRole('financeiro');
        $fin->usuarios()->attach($tes->id);
        $tipo = ProtocoloTipo::where('nome', 'Comunicação interna')->firstOrFail();
        $this->actingAs($tes)->post('/protocolo', ['tipo_id' => $tipo->id, 'assunto' => 'Balancete', 'nivel_acesso' => 'restrito']);
        $p = ProtocoloProcesso::latest('id')->firstOrFail();

        foreach (['presidente', 'presidente_deliberativo'] as $perfil) {
            $pres = User::factory()->create(['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
            $pres->assignRole($perfil);
            $this->actingAs($pres)->get(route('protocolo.show', $p))->assertOk();
        }
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->get(route('protocolo.show', $p))->assertForbidden();
        $this->actingAs($admin)->get(route('financeiro.index'))->assertRedirect();
        $this->actingAs($admin)->get(route('juridico.casos.index'))->assertRedirect();
        // mas continua configurando o sistema
        $this->actingAs($admin)->get(route('cadastros.index'))->assertOk();
    }

    public function test_quadro_nao_tira_vinculo_pelo_cargo(): void
    {
        $sec = ProtocoloUnidade::where('sigla', 'SEC')->firstOrFail();
        $u = User::factory()->create();
        $u->assignRole('moderador');
        DB::table('protocolo_unidade_user')->insert(['user_id' => $u->id, 'unidade_id' => $sec->id, 'por_cargo' => true]);
        $pres = User::factory()->create(['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
        $pres->assignRole('presidente');
        $this->actingAs($pres)->put(route('protocolo.config.membros'), ['pessoas' => [$u->id], 'membros' => []])->assertRedirect();
        $this->assertTrue(DB::table('protocolo_unidade_user')->where('user_id', $u->id)->where('unidade_id', $sec->id)->exists());
    }
}
