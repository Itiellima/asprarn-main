<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\DiretoriaMembro;
use App\Models\EquipamentoAcesso;
use App\Models\ProtocoloUnidade;
use App\Models\SessaoAcesso;
use App\Models\User;
use App\Services\Protocolo\SetoresPorCargoService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** 29/12/2026: perfil "membro de setor" que voltava sozinho e equipamentos com nome em Acessos ao sistema */
class EquipamentosEPerfilSetorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function presidente(): User
    {
        $p = User::factory()->create();
        $p->assignRole('presidente');
        $p->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();

        return $p;
    }

    public function test_membro_de_setor_desmarcado_nao_volta_sozinho(): void
    {
        $a = Associado::forceCreate(['nome' => 'PRESIDENTE TESTE', 'cpf' => '52998224725']);
        $pessoal = User::factory()->create(['associado_id' => $a->id]);
        $pessoal->assignRole('associado');
        $funcao = DB::table('diretoria_funcoes')->insertGetId(['nome' => 'Presidente Teste', 'descricao' => 'Presidente', 'created_at' => now(), 'updated_at' => now()]);
        ProtocoloUnidade::where('sigla', 'PRES')->firstOrFail()->update(['cargos' => [$funcao]]);
        DiretoriaMembro::forceCreate(['associado_id' => $a->id, 'diretoria_funcoes_id' => $funcao, 'ativo' => true]);
        app(SetoresPorCargoService::class)->sincronizar();
        $this->assertTrue($pessoal->fresh()->hasRole('membro_setor'), 'o cargo deu o setor e o perfil (situação do erro)');

        // A Presidência deixa só "associado" na conta pessoal
        $this->actingAs($this->presidente())->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('usuarios.updateRole', $pessoal), ['roles' => ['associado']]);
        $pessoal = $pessoal->fresh();
        $this->assertFalse($pessoal->hasRole('membro_setor'));
        $this->assertFalse($pessoal->unidadesProtocolo()->exists());
        $this->assertTrue((bool) $pessoal->cargo_em_outra_conta);

        // Próximo login e conferência diária: continua só associado
        app(SetoresPorCargoService::class)->sincronizar($pessoal);
        app(SetoresPorCargoService::class)->sincronizar();
        $pessoal = $pessoal->fresh();
        $this->assertSame(['associado'], $pessoal->getRoleNames()->all());
        $this->assertFalse($pessoal->unidadesProtocolo()->exists());

        // Marcar de novo devolve o setor do cargo
        $this->actingAs($this->presidente())->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('usuarios.updateRole', $pessoal), ['roles' => ['associado', 'membro_setor']]);
        $this->assertTrue($pessoal->fresh()->unidadesProtocolo()->where('sigla', 'PRES')->exists());
    }

    public function test_dar_nome_ao_aparelho_e_ao_ip(): void
    {
        $func = User::factory()->create(['name' => 'Assistente Teste']);
        $func->assignRole('moderador');
        $func->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();

        // Entrada pelo computador: o navegador recebe a marca e a sessão guarda o hash
        $this->app['request']->server->set('REMOTE_ADDR', '177.10.20.30');
        event(new \Illuminate\Auth\Events\Login('web', $func, false));
        $this->assertTrue(\Illuminate\Support\Facades\Cookie::hasQueued('aspra_aparelho'), 'o navegador recebe a marca do aparelho');
        $s1 = SessaoAcesso::latest('id')->firstOrFail();
        $this->assertNotNull($s1->marca_hash);

        $pres = $this->presidente();
        $this->actingAs($pres)->post(route('auditoria.nomearAparelho', $s1), ['nome' => 'Computador da recepção', 'da_aspra' => '1'])->assertSessionHas('success');
        $this->actingAs($pres)->post(route('auditoria.nomearIp', $s1), ['nome' => 'Internet da sede', 'da_aspra' => '1'])->assertSessionHas('success');
        $this->assertSame('Computador da recepção', $s1->fresh()->equipamento->nome);

        // Próxima entrada pelo mesmo navegador (mesma marca) já sai com o nome
        $marca = \Illuminate\Support\Facades\Cookie::queued('aspra_aparelho')->getValue();
        $this->app['request']->cookies->set('aspra_aparelho', $marca);
        $this->app['request']->server->set('REMOTE_ADDR', '177.10.20.30');
        event(new \Illuminate\Auth\Events\Login('web', $func, false));
        $s2 = SessaoAcesso::latest('id')->firstOrFail();
        $this->assertSame($s1->marca_hash, $s2->marca_hash);
        $this->assertSame('Computador da recepção', $s2->equipamento?->nome);
        $this->assertSame('Internet da sede', $s2->rede?->nome);

        $this->actingAs($pres)->get(route('auditoria.acessos', ['equipamento' => 'aspra']))->assertOk()
            ->assertSee('Computador da recepção')->assertSee('Internet da sede')->assertSee('em aparelho da ASPRA');
        $this->actingAs($pres)->get(route('auditoria.equipamentos'))->assertOk()->assertSee('Assistente Teste');

        // Funcionário não vê nem dá nome
        $this->assertContains($this->actingAs($func)->get(route('auditoria.equipamentos'))->status(), [302, 403]);
    }
}
