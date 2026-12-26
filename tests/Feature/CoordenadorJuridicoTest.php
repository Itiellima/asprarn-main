<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\IaConfiguracao;
use App\Models\Juridico\Caso;
use App\Models\Juridico\TipoCaso;
use App\Models\User;
use App\Exceptions\AprovacaoException;
use App\Services\Juridico\CasoService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Coordenador(a) Jurídico(a): coordena o setor, distribui casos, cuida da equipe e libera dados à IA */
class CoordenadorJuridicoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function usuario(array $perfis, array $extra = []): User
    {
        $u = User::factory()->create($extra + ['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x'), 'oab' => '1234', 'oab_uf' => 'RN']);
        $u->assignRole($perfis);

        return $u;
    }

    /** O middleware de perfil devolve 403 ou volta para o início com aviso */
    private function negado($r): void
    {
        $this->assertContains($r->status(), [302, 403]);
        if ($r->status() === 302) {
            $this->assertStringNotContainsString('/juridico', (string) $r->headers->get('Location'));
        }
    }

    private function coordenador(): User
    {
        return $this->usuario(['coordenador_juridico', 'advogado']);
    }

    private function caso(User $u, array $extra = []): Caso
    {
        return app(CasoService::class)->abrir($u, $extra + ['tipo_id' => TipoCaso::where('categoria', 'individual')->firstOrFail()->id,
            'titulo' => 'Caso de teste', 'associados' => [], 'responsaveis' => []]);
    }

    public function test_coordenador_ve_todos_os_casos_inclusive_sigilosos(): void
    {
        $adv = $this->usuario(['advogado']);
        $sigiloso = $this->caso($adv, ['sigiloso' => true, 'responsaveis' => [$adv->id => null]]);
        $coord = $this->coordenador();
        $outroAdv = $this->usuario(['advogado']);

        $this->actingAs($coord)->get(route('juridico.casos.show', $sigiloso))->assertOk();
        $this->actingAs($outroAdv)->get(route('juridico.casos.show', $sigiloso))->assertForbidden();
        $this->assertTrue(app(CasoService::class)->visiveis($coord)->whereKey($sigiloso->id)->exists());
    }

    public function test_perfil_de_coordenador_sem_advogado_nao_da_poderes(): void
    {
        $adv = $this->usuario(['advogado']);
        $sigiloso = $this->caso($adv, ['sigiloso' => true, 'responsaveis' => [$adv->id => null]]);
        $soCoord = $this->usuario(['coordenador_juridico']);

        $this->assertFalse($soCoord->coordenaJuridico());
        $this->assertFalse(app(CasoService::class)->podeVer($soCoord, $sigiloso));
    }

    public function test_coordenador_distribui_caso_e_fica_no_historico_e_na_auditoria(): void
    {
        $coord = $this->coordenador();
        $adv = $this->usuario(['advogado']);
        $est = $this->usuario(['estagiario']);
        $caso = $this->caso($adv);

        $this->actingAs($coord)->get(route('juridico.painel'))->assertOk()->assertSee('casos sem responsável')->assertSee($caso->numero);

        $this->actingAs($coord)->post(route('juridico.casos.distribuir', $caso), ['responsaveis' => [$adv->id, $est->id]])->assertSessionHas('success');
        $this->assertEqualsCanonicalizing([$adv->id, $est->id], $caso->responsaveis()->pluck('users.id')->all());
        $this->assertTrue($caso->andamentos()->where('tipo', 'distribuicao')->where('visivel_associado', false)->exists());
        $this->assertTrue(Auditoria::where('evento', 'juridico_caso_distribuido')->where('user_id', $coord->id)->exists());
    }

    public function test_advogado_comum_nao_distribui(): void
    {
        $adv = $this->usuario(['advogado']);
        $outro = $this->usuario(['advogado']);
        $caso = $this->caso($adv);

        $this->actingAs($outro)->post(route('juridico.casos.distribuir', $caso), ['responsaveis' => [$outro->id]])->assertSessionHas('error');
        $this->assertSame(0, $caso->responsaveis()->count());
    }

    public function test_coordenador_inclui_e_retira_perfis_da_equipe(): void
    {
        $coord = $this->coordenador();
        $pessoa = User::factory()->create(['email' => 'maria@exemplo.com']);

        $this->actingAs($coord)->post(route('juridico.equipe.incluir'), ['email' => 'MARIA@exemplo.com', 'perfil' => 'estagiario'])->assertSessionHas('success');
        $this->assertTrue($pessoa->fresh()->hasRole('estagiario'));

        // Conta nova: nasce com o perfil e recebe o link para criar a senha
        $this->actingAs($coord)->post(route('juridico.equipe.incluir'), ['email' => 'novo.adv@exemplo.com', 'nome' => 'Fulano de Tal Advogado', 'perfil' => 'advogado', 'oab' => '9.876', 'oab_uf' => 'rn'])
            ->assertSessionHas('linkAcesso');
        $novo = User::where('email', 'novo.adv@exemplo.com')->first();
        $this->assertTrue($novo->hasRole('advogado'));
        $this->assertSame('9876', $novo->oab);

        // Quem sai da equipe deixa de ser responsável pelos casos
        $caso = $this->caso($coord, ['responsaveis' => [$pessoa->id => null]]);
        $this->actingAs($coord)->delete(route('juridico.equipe.retirar', [$pessoa, 'estagiario']))->assertSessionHas('success');
        $this->assertFalse($pessoa->fresh()->hasRole('estagiario'));
        $this->assertSame(0, $caso->responsaveis()->count());

        $this->assertSame(3, Auditoria::where('evento', 'perfis_alterados')->where('user_id', $coord->id)->count());
    }

    public function test_coordenador_nao_altera_presidencia_outro_coordenador_nem_a_si(): void
    {
        $coord = $this->coordenador();
        $presidente = $this->usuario(['presidente', 'advogado']);
        $outroCoord = $this->coordenador();

        $this->actingAs($coord)->delete(route('juridico.equipe.retirar', [$presidente, 'advogado']))->assertSessionHas('error');
        $this->actingAs($coord)->delete(route('juridico.equipe.retirar', [$outroCoord, 'advogado']))->assertSessionHas('error');
        $this->actingAs($coord)->delete(route('juridico.equipe.retirar', [$coord, 'advogado']))->assertSessionHas('error');
        $this->assertTrue($presidente->fresh()->hasRole('advogado') && $outroCoord->fresh()->hasRole('advogado') && $coord->fresh()->hasRole('advogado'));

        // Não dá perfis fora do Jurídico
        $this->actingAs($coord)->post(route('juridico.equipe.incluir'), ['email' => 'x@exemplo.com', 'nome' => 'Pessoa Qualquer', 'perfil' => 'financeiro'])->assertSessionHasErrors('perfil');
    }

    public function test_advogado_comum_nao_gerencia_equipe(): void
    {
        $adv = $this->usuario(['advogado']);
        $this->negado($this->actingAs($adv)->get(route('juridico.equipe.index')));
        $this->negado($this->actingAs($adv)->post(route('juridico.equipe.incluir'), ['email' => 'y@exemplo.com', 'perfil' => 'estagiario']));
        $this->assertFalse(User::where('email', 'y@exemplo.com')->exists());
    }

    public function test_coordenador_nao_entra_em_outros_setores(): void
    {
        $coord = $this->coordenador();
        $this->negado($this->actingAs($coord)->get('/financeiro'));
        $this->negado($this->actingAs($coord)->get(route('usuarios.index')));
        $this->negado($this->actingAs($coord)->get('/prestacoes'));
    }

    public function test_coordenador_pode_liberar_dados_a_ia(): void
    {
        $c = IaConfiguracao::atual();
        $c->update(['perfis' => ['advogado', 'coordenador_juridico'], 'perfis_liberam_dados' => ['coordenador_juridico']]);
        $this->assertTrue($c->fresh()->podeLiberar($this->coordenador()));
    }

    public function test_presidencia_so_da_coordenador_junto_com_advogado(): void
    {
        $presidente = $this->usuario(['presidente']);
        $alvo = User::factory()->create();
        $this->actingAs($presidente);

        $this->expectException(AprovacaoException::class);
        app(\App\Services\AprovacaoService::class)->executarOuSolicitar('usuario_perfis', $presidente, ['user_id' => $alvo->id, 'roles' => ['coordenador_juridico']], 'teste');
    }
}
