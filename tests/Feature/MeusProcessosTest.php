<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\Juridico\Caso;
use App\Models\Juridico\Movimento;
use App\Models\Juridico\TipoCaso;
use App\Models\User;
use App\Services\Juridico\CasoService;
use App\Services\Juridico\DataJudService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/** Processos na área do associado com dados públicos (CNJ/DataJud) e opção de esconder arquivados (25/12/2026) */
class MeusProcessosTest extends TestCase
{
    use RefreshDatabase;

    private User $adv;
    private Associado $a;
    private User $ua;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('documentos');
        $this->adv = User::factory()->create(['oab' => '18314', 'two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
        $this->adv->assignRole('advogado');
        $this->a = Associado::forceCreate(['nome' => 'CABO TESTE', 'cpf' => '52998224725']);
        $this->ua = User::factory()->create(['associado_id' => $this->a->id]);
        $this->ua->assignRole('associado');
    }

    private function caso(array $extra = []): Caso
    {
        return app(CasoService::class)->abrir($this->adv, $extra + ['tipo_id' => TipoCaso::where('categoria', 'individual')->firstOrFail()->id,
            'titulo' => 'Promoção do Cabo', 'associados' => [$this->a->id], 'responsaveis' => [$this->adv->id => null]]);
    }

    public function test_tribunal_pelo_numero_cnj(): void
    {
        $s = app(DataJudService::class);
        $this->assertSame('tjrn', $s->tribunal('0838522-63.2023.8.20.5001'));
        $this->assertSame('trf5', $s->tribunal('0800001-11.2024.4.05.8400'));
        $this->assertSame('stj', $s->tribunal('0000001-11.2024.3.00.0000'));
        $this->assertNull($s->tribunal('123'));
    }

    public function test_cnj_atualiza_vara_instancia_movimentos_e_associado_ve(): void
    {
        config(['services.datajud.key' => 'chave-publica']);
        $caso = $this->caso(['numero_processo' => '0838522-63.2023.8.20.5001']);
        Http::fake(['api-publica.datajud.cnj.jus.br/api_publica_tjrn/_search' => Http::response(['hits' => ['hits' => [['_source' => [
            'classe' => ['nome' => 'Procedimento Comum Cível'], 'orgaoJulgador' => ['nome' => '5ª Vara da Fazenda Pública de Natal'], 'grau' => 'G1',
            'dataHoraUltimaAtualizacao' => '2027-02-10T10:00:00.000Z',
            'movimentos' => [
                ['codigo' => 26, 'nome' => 'Distribuição', 'dataHora' => '2023-08-01T10:00:00.000Z'],
                ['codigo' => 219, 'nome' => 'Procedência', 'dataHora' => '2027-02-10T09:00:00.000Z', 'complementosTabelados' => [['nome' => 'sentença']]],
            ],
        ]]]]])]);

        $this->actingAs($this->adv)->post(route('juridico.casos.cnj', $caso))->assertSessionHas('success');
        $caso->refresh();
        $this->assertSame('5ª Vara da Fazenda Pública de Natal', $caso->orgao);
        $this->assertSame('1º grau', $caso->instancia);
        $this->assertStringContainsString('Procedência', $caso->ultima_movimentacao);
        $this->assertTrue(Movimento::where('caso_id', $caso->id)->where('decisao', true)->exists());
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'APIKey chave-publica') && $r['query']['match']['numeroProcesso'] === '08385226320238205001');

        // de novo: não repete movimentos
        $this->actingAs($this->adv)->post(route('juridico.casos.cnj', $caso));
        $this->assertSame(2, Movimento::where('caso_id', $caso->id)->count());

        // magistrado informado pela equipe
        $this->actingAs($this->adv)->put(route('juridico.casos.update', $caso), ['titulo' => $caso->titulo, 'numero_processo' => $caso->numero_processo,
            'orgao' => $caso->orgao, 'magistrado' => 'Dr. Juiz de Direito', 'instancia' => '1º grau', 'responsaveis' => [$this->adv->id]])->assertSessionHas('success');

        $this->actingAs($this->ua)->get(route('meus-processos.index'))->assertOk()
            ->assertSee('5ª Vara da Fazenda Pública de Natal')->assertSee('Dr. Juiz de Direito')->assertSee('Procedência')->assertSee('Decisões')->assertSee('Ativo');
        $this->actingAs($this->ua)->get('/dashboard')->assertOk()->assertSee('Última movimentação');
    }

    public function test_cnj_lento_a_madrugada_tenta_de_novo_e_o_botao_nao(): void
    {
        Sleep::fake();
        config(['services.datajud.key' => 'chave-publica']);
        $caso = $this->caso(['numero_processo' => '0838522-63.2023.8.20.5001']);
        $achou = ['hits' => ['hits' => [['_source' => ['grau' => 'G1', 'movimentos' => [['codigo' => 26, 'nome' => 'Distribuição', 'dataHora' => '2023-08-01T10:00:00.000Z']]]]]]];
        Http::fakeSequence('api-publica.datajud.cnj.jus.br/*')
            ->pushFailedConnection()->push($achou)  // madrugada: não respondeu, na segunda respondeu
            ->pushStatus(503)                       // botão: uma tentativa só
            ->pushStatus(401);                      // madrugada: chave recusada não adianta repetir

        $this->artisan('juridico:atualizar-processos')->assertSuccessful();
        Http::assertSentCount(2);
        $this->assertSame(1, Movimento::where('caso_id', $caso->id)->count());
        $this->assertNull($caso->fresh()->datajud_erro);

        $this->actingAs($this->adv)->post(route('juridico.casos.cnj', $caso))->assertSessionHas('error', 'O CNJ não respondeu (erro 503).');
        Http::assertSentCount(3);

        $this->artisan('juridico:atualizar-processos')->assertSuccessful();
        $this->assertStringContainsString('401', $caso->fresh()->datajud_erro);
        Http::assertSentCount(4);
    }

    public function test_associado_esconde_arquivados_e_nao_ve_processo_dos_outros(): void
    {
        $ativo = $this->caso(['titulo' => 'Processo ativo X']);
        $arq = $this->caso(['titulo' => 'Processo antigo Y']);
        app(CasoService::class)->encerrar($this->adv, $arq, 'procedente', 'Fim');
        $outroA = Associado::forceCreate(['nome' => 'OUTRO', 'cpf' => '11144477735']);
        app(CasoService::class)->abrir($this->adv, ['tipo_id' => TipoCaso::where('categoria', 'individual')->firstOrFail()->id, 'titulo' => 'Processo de outra pessoa Z',
            'associados' => [$outroA->id], 'responsaveis' => []]);

        $this->actingAs($this->ua)->get(route('meus-processos.index'))->assertSee('Processo ativo X')->assertSee('Processo antigo Y')->assertSee('Arquivado')->assertDontSee('outra pessoa Z');
        $this->actingAs($this->ua)->post(route('meus-processos.arquivados'))->assertRedirect();
        $this->assertTrue((bool) $this->ua->fresh()->ocultar_processos_arquivados);
        $this->actingAs($this->ua->fresh())->get(route('meus-processos.index'))->assertSee('Processo ativo X')->assertDontSee('Processo antigo Y');
    }
}
