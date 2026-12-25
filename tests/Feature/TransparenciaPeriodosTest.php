<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Financeiro\DecisaoInstancia;
use App\Models\Financeiro\Publicacao;
use App\Models\Financeiro\TransparenciaConfig;
use App\Models\PrestacaoContas;
use App\Models\User;
use App\Services\Financeiro\TransparenciaService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Transparência: períodos (mensal a mandato) e instâncias (Conselho Fiscal < Conselho Deliberativo < Assembleia Geral) */
class TransparenciaPeriodosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('documentos');
        // Nos testes de períodos e instâncias, tudo já liberado para divulgação (o fluxo de divulgação tem teste próprio)
        $this->tudoDivulgado = Publicacao::create(['periodicidade' => 'anual', 'nome' => 'Tudo', 'inicio' => '2020-01-01', 'fim' => '2030-12-01', 'status' => Publicacao::PUBLICADA]);
    }

    private Publicacao $tudoDivulgado;

    private function mes(string $ym, string $status = PrestacaoContas::APROVADA, float $despesa = 100): PrestacaoContas
    {
        return PrestacaoContas::forceCreate([
            'competencia' => $ym . '-01', 'status' => $status, 'hash_resumo' => str_repeat('a', 64),
            'resumo' => ['despesas_por_categoria' => ['Energia' => ['valor' => $despesa]], 'receitas_por_categoria' => ['Mensalidades' => ['valor' => 500]]],
            'receitas' => 500, 'despesas' => $despesa, 'saldo_final' => 400,
        ]);
    }

    private function decisao(string $instancia, string $inicio, string $fim, string $resultado = 'aprovada', string $tipo = 'periodo', string $descricao = 'Teste'): DecisaoInstancia
    {
        return DecisaoInstancia::create(['instancia' => $instancia, 'tipo' => $tipo, 'descricao' => $descricao, 'inicio' => $inicio . '-01', 'fim' => $fim . '-01',
            'data_decisao' => '2026-12-20', 'resultado' => $resultado]);
    }

    private function associado(): User
    {
        $u = User::factory()->create();
        $u->assignRole('associado');

        return $u;
    }

    public function test_trimestre_so_aparece_com_todos_os_meses_aprovados(): void
    {
        $this->mes('2026-01');
        $this->mes('2026-02');
        $s = app(TransparenciaService::class);
        $this->assertCount(0, $s->periodos('trimestral'));
        $this->assertCount(2, $s->periodos('mensal'));
        $this->assertTrue($s->periodos('anual')->first()['parcial']);

        $this->mes('2026-03');
        $s = app(TransparenciaService::class);
        $this->assertSame('1º trimestre de 2026', $s->periodos('trimestral')->first()['nome']);
        $this->assertCount(0, $s->periodos('quadrimestral'));
    }

    public function test_conselho_deliberativo_aprova_mes_reprovado_ou_sem_conselho_fiscal(): void
    {
        $this->mes('2026-01', PrestacaoContas::REPROVADA);
        $this->mes('2026-02', PrestacaoContas::EM_ANALISE); // Conselho Fiscal não decidiu (faltou)
        $s = app(TransparenciaService::class);
        $this->assertCount(0, $s->aprovadas());

        $this->decisao('conselho_deliberativo', '2026-01', '2026-02');
        $aprovadas = app(TransparenciaService::class)->aprovadas();
        $this->assertCount(2, $aprovadas);
        $this->assertSame('conselho_deliberativo', $aprovadas->first()->decisao_final['instancia']);

        $this->actingAs($this->associado())->get('/transparencia?periodicidade=mensal')->assertOk()->assertSee('Aprovada pelo Conselho Deliberativo');
    }

    public function test_assembleia_geral_prevalece_sobre_os_conselhos(): void
    {
        $this->mes('2026-01');
        $this->decisao('conselho_deliberativo', '2026-01', '2026-01', 'aprovada');
        $this->decisao('assembleia_geral', '2026-01', '2026-01', 'reprovada');

        $this->assertCount(0, app(TransparenciaService::class)->aprovadas());
    }

    public function test_mandato_com_selo_e_ata_para_o_associado(): void
    {
        foreach (['2026-01', '2026-02', '2026-03'] as $m) {
            $this->mes($m);
        }
        $presidente = User::factory()->create(['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
        $presidente->assignRole('presidente');

        $this->actingAs($presidente)->withSession(['auth.password_confirmed_at' => time()])->post(route('transparencia.config.registrar'), [
            'instancia' => 'assembleia_geral', 'tipo' => 'mandato', 'descricao' => 'Mandato 2023–2026', 'inicio' => '2026-01', 'fim' => '2026-03',
            'data_decisao' => '2026-12-20', 'resultado' => 'aprovada', 'ata' => UploadedFile::fake()->create('ata.pdf', 50, 'application/pdf'),
        ])->assertSessionHas('success');
        $decisao = DecisaoInstancia::firstOrFail();
        $this->assertTrue(Auditoria::where('evento', 'contas_decisao_instancia')->exists());

        $associado = $this->associado();
        $this->actingAs($associado)->get('/transparencia?periodicidade=mandato')->assertOk()
            ->assertSee('Mandato 2023–2026')->assertSee('Aprovada pela Assembleia Geral em 20/12/2026');
        $this->actingAs($associado)->get(route('transparencia.ata', $decisao))->assertOk();
    }

    public function test_presidencia_escolhe_os_periodos_e_o_anual_fica_sempre(): void
    {
        $presidente = User::factory()->create(['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
        $presidente->assignRole('presidente_deliberativo');

        $this->actingAs($presidente)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('transparencia.config.periodos'), ['periodicidades' => ['trimestral']])->assertSessionHas('success');
        $this->assertSame(['trimestral', 'anual'], array_keys(TransparenciaConfig::atual()->ligadas()));

        // Periodicidade desligada volta para o anual
        $this->mes('2026-01');
        $this->actingAs($this->associado())->get('/transparencia?periodicidade=mensal')->assertOk()->assertSee('2026 (parcial');
    }

    public function test_tesoureiro_pede_divulgacao_e_presidente_da_o_aval(): void
    {
        $this->tudoDivulgado->delete();
        foreach (['2026-01', '2026-02'] as $m) {
            $this->mes($m);
        }
        $associado = $this->associado();
        $this->actingAs($associado)->get('/transparencia?periodicidade=bimestral')->assertOk()->assertDontSee('Entrou no período');

        $tesoureiro = User::factory()->create(['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
        $tesoureiro->assignRole('financeiro');
        $presidente = User::factory()->create(['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
        $presidente->assignRole('presidente');
        $sessao = ['auth.password_confirmed_at' => time()];

        // Presidente não pede; Tesoureiro pede
        $this->actingAs($presidente)->withSession($sessao)->post(route('transparencia.config.divulgar'), ['periodicidade' => 'bimestral', 'periodo' => '2026-0'])->assertForbidden();
        $this->actingAs($tesoureiro)->withSession($sessao)->post(route('transparencia.config.divulgar'), ['periodicidade' => 'bimestral', 'periodo' => '2026-0'])->assertSessionHas('success');
        $pub = Publicacao::firstOrFail();
        $this->assertSame(Publicacao::AGUARDANDO, $pub->status);
        $this->actingAs($associado)->get('/transparencia?periodicidade=bimestral')->assertDontSee('Entrou no período');

        // Tesoureiro não dá o aval; Presidente dá
        $this->actingAs($tesoureiro)->withSession($sessao)->post(route('transparencia.config.decidir', $pub), ['acao' => 'aval'])->assertForbidden();
        $this->actingAs($presidente)->withSession($sessao)->post(route('transparencia.config.decidir', $pub), ['acao' => 'aval'])->assertSessionHas('success');
        $this->actingAs($associado)->get('/transparencia?periodicidade=bimestral')->assertSee('Entrou no período')->assertSee('1º bimestre de 2026');
        $this->assertTrue(Auditoria::where('evento', 'transparencia_divulgacao_aval')->where('user_id', $presidente->id)->exists());

        // Suspensão com motivo tira da tela do associado
        $this->actingAs($presidente)->withSession($sessao)->post(route('transparencia.config.decidir', $pub), ['acao' => 'suspender', 'motivo' => 'Erro encontrado no lançamento'])->assertSessionHas('success');
        $this->actingAs($associado)->get('/transparencia?periodicidade=bimestral')->assertDontSee('Entrou no período');
    }

    public function test_associado_e_conselho_fiscal_nao_configuram(): void
    {
        $this->actingAs($this->associado())->get(route('transparencia.config.index'))->assertRedirect();
        $cf = User::factory()->create();
        $cf->assignRole('conselho_fiscal');
        $r = $this->actingAs($cf)->post(route('transparencia.config.registrar'), []);
        $this->assertContains($r->status(), [302, 403]);
        $this->assertSame(0, DecisaoInstancia::count());
    }
}
