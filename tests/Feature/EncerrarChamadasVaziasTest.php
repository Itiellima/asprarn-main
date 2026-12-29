<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\Reuniao\Reuniao;
use App\Models\User;
use App\Models\Video\Sala;
use App\Services\Video\EncerramentoAutomatico;
use App\Services\Video\ReuniaoService;
use App\Services\Video\VideoService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Chamadas de vídeo que ficaram vazias são encerradas sozinhas, com o horário do último sinal */
class EncerrarChamadasVaziasTest extends TestCase
{
    use RefreshDatabase;

    private User $pres;

    private User $assoc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Carbon::setTestNow('2026-12-29 10:00:00');
        $this->pres = User::factory()->create(['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
        $this->pres->assignRole('presidente');
        $a = Associado::forceCreate(['nome' => 'SD FULANO', 'cpf' => '52998224725']);
        $this->assoc = User::factory()->create(['associado_id' => $a->id]);
        $this->assoc->assignRole('associado');
    }

    private function em(string $hora): void
    {
        Carbon::setTestNow("2026-12-29 {$hora}");
    }

    private function limpar(): array
    {
        return app(EncerramentoAutomatico::class)->executar();
    }

    private function sala(): Sala
    {
        $s = app(VideoService::class)->entrarNaEspera($this->assoc, 'juridico', null);
        app(VideoService::class)->atender($this->pres, $s);

        return $s->fresh();
    }

    private function sinal(User $u, Sala $s)
    {
        return $this->actingAs($u)->getJson(route('video.estado', $s))->assertOk();
    }

    public function test_atendimento_vazio_encerra_com_o_horario_do_ultimo_sinal(): void
    {
        $s = $this->sala();
        $s->update(['gravacao' => 'gravando']);
        $this->em('10:20:00');
        $this->sinal($this->pres, $s);
        $this->sinal($this->assoc, $s);
        $this->em('10:24:00');
        $this->assertSame(0, $this->limpar()['atendimentos']);
        $this->em('10:26:00');
        $this->artisan('aspra:encerrar-chamadas-vazias')->assertSuccessful();

        $s->refresh();
        $this->assertSame('encerrada', $s->status);
        $this->assertSame('20:00', $s->duracao());
        $this->assertNotSame('gravando', $s->gravacao);
        $this->assertDatabaseHas('auditorias', ['evento' => 'video_encerrado_automatico', 'recurso_id' => $s->id, 'user_id' => null]);
        // O associado fica livre para pedir outro atendimento
        $this->assertNotSame($s->id, app(VideoService::class)->entrarNaEspera($this->assoc, 'convenios', null)->id);
    }

    public function test_sala_aberta_antes_desta_versao_usa_o_sinal_do_associado(): void
    {
        $s = $this->sala();
        $s->update(['visto_associado_em' => '2026-12-29 10:30:00', 'visto_atendente_em' => null]);
        $this->em('12:00:00');
        $this->limpar();
        $this->assertSame('30:00', $s->fresh()->duracao());
    }

    public function test_quem_fica_sozinho_e_avisado_e_a_chamada_encerra_em_dez_minutos(): void
    {
        $s = $this->sala();
        $this->em('10:05:00');
        $this->sinal($this->assoc, $s);
        $this->sinal($this->pres, $s)->assertJson(['outro_ausente' => false]);
        $this->em('10:14:00');
        $this->sinal($this->pres, $s)->assertJson(['outro_ausente' => true]);
        $this->assertSame(0, $this->limpar()['atendimentos']);
        $this->em('10:16:00');
        $this->sinal($this->pres, $s);
        $this->assertSame(1, $this->limpar()['atendimentos']);
        $this->assertSame('05:00', $s->fresh()->duracao());
        $this->sinal($this->pres, $s)->assertJson(['status' => 'encerrada', 'outro_ausente' => false]);
    }

    public function test_chamada_longa_com_os_dois_continua_e_a_fila_de_espera_nao_e_tocada(): void
    {
        $s = $this->sala();
        $this->em('13:00:00');
        $this->sinal($this->pres, $s);
        $this->sinal($this->assoc, $s);
        $espera = Sala::create(['codigo' => 'espera', 'area' => 'juridico', 'user_id' => $this->pres->id, 'status' => 'espera', 'entrou_espera_em' => now()->subDays(3)]);
        $this->assertSame(0, $this->limpar()['atendimentos']);
        $this->assertSame('espera', $espera->fresh()->status);
    }

    public function test_associado_chamado_que_nao_entrou_cancela_em_24_horas(): void
    {
        $s = app(VideoService::class)->convidar($this->pres, $this->assoc->associado, 'juridico', null);
        $this->em('23:00:00');
        $this->assertSame(0, $this->limpar()['atendimentos']);
        Carbon::setTestNow('2026-12-30 10:01:00');
        $this->assertSame(1, $this->limpar()['atendimentos']);
        $this->assertSame('cancelada', $s->fresh()->status);
    }

    private function reuniao(array $d = []): Reuniao
    {
        $this->actingAs($this->pres)->post(route('reunioes.store'), $d + ['titulo' => 'Reunião dos diretores', 'tipo' => 'diretoria', 'modo' => 'sistema'])->assertRedirect();
        $r = Reuniao::latest('id')->firstOrFail();
        app(ReuniaoService::class)->entrarUsuario($this->pres, $r, true, null, null);

        return $r->fresh();
    }

    public function test_reuniao_vazia_encerra_com_votacao_presenca_e_horario_certos(): void
    {
        $r = $this->reuniao();
        $s = app(ReuniaoService::class);
        $v = $s->criarVotacao($this->pres, $r, 'Aprova?', ['Sim', 'Não'], 'nominal');
        $p = $r->participantes()->firstOrFail();
        $this->em('10:30:00');
        $s->marcarVisto($r, $p);
        $this->assertSame(0, $this->limpar()['reunioes'], 'Com uma pessoa, continua aberta');
        $this->em('10:31:00');
        $s->sair($r, $p); // recua o visto_em: o que vale é a hora da saída
        $this->em('10:45:00');
        $this->assertSame(0, $this->limpar()['reunioes']);
        $this->em('10:47:00');
        $this->assertSame(1, $this->limpar()['reunioes']);

        $r->refresh();
        $this->assertSame('encerrada', $r->status);
        $this->assertSame('10:31', $r->encerrada_em->format('H:i'));
        $this->assertSame('10:31', $p->fresh()->saiu_em->format('H:i'));
        $this->assertNotNull($p->fresh()->codigo_presenca);
        $this->assertSame('encerrada', $v->fresh()->status);
        $this->assertDatabaseHas('auditorias', ['evento' => 'reuniao_encerrada_automatica', 'recurso_id' => $r->id, 'user_id' => null]);
        $this->assertDatabaseHas('auditorias', ['evento' => 'reuniao_votacao_encerrada', 'user_id' => null]);
    }

    public function test_quem_perdeu_a_conexao_sai_no_ultimo_sinal(): void
    {
        $r = $this->reuniao();
        $p = $r->participantes()->firstOrFail();
        $this->em('10:10:00');
        app(ReuniaoService::class)->marcarVisto($r, $p);
        $this->em('10:26:00');
        $this->limpar();
        $this->assertSame('10:10', $p->fresh()->saiu_em->format('H:i'));
    }

    public function test_reuniao_testada_antes_da_hora_e_reuniao_ampla_nao_encerram(): void
    {
        $r = $this->reuniao();
        $r->update(['inicio_previsto' => '2026-12-29 14:00:00']);
        $ampla = $this->reuniao();
        $ampla->update(['modo' => 'ampla', 'link_externo' => 'https://exemplo.org/sala']);
        $this->em('14:10:00');
        $this->assertSame(0, $this->limpar()['reunioes']);
        $this->em('14:16:00');
        $this->assertSame(1, $this->limpar()['reunioes']);
        $this->assertSame('aberta', $ampla->fresh()->status);
    }
}
