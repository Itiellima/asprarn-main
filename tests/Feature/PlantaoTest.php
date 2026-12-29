<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\Plantao\Caso;
use App\Models\ProtocoloUnidade;
use App\Models\User;
use App\Models\Video\Sala;
use App\Services\Plantao\PlantaoService;
use App\Services\Video\VideoService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** 29/12/2026: PLANTÃO (escala, botão, casos dos três canais e distribuição manual) e aviso de chamada por vídeo */
class PlantaoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function u(array $perfis, array $extra = []): User
    {
        $u = User::factory()->create($extra + ['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
        $u->assignRole($perfis);

        return $u;
    }

    public function test_plantao_completo(): void
    {
        $financeiro = $this->u(['financeiro']);           // qualquer setor pode ficar de plantão
        $diretoraAdm = $this->u(['membro_setor']);
        ProtocoloUnidade::where('sigla', 'DADM')->firstOrFail()->usuarios()->attach($diretoraAdm->id);
        $advogado = $this->u(['advogado'], ['oab' => '1234']);
        $a = Associado::forceCreate(['nome' => 'JOSE PLANTAO', 'cpf' => '52998224725']);
        $assoc = $this->u(['associado'], ['associado_id' => $a->id]);

        // Sem plantão: não atende a fila do Plantão
        $video = app(VideoService::class);
        $this->assertNotContains('plantao', $video->areasDe($financeiro));

        // Entra de plantão pelo botão
        $this->actingAs($financeiro)->post(route('plantao.entrar'))->assertSessionHas('success');
        $this->assertContains('plantao', $video->areasDe($financeiro));

        // Associado liga para o Plantão: aparece na fila e no aviso de chamada
        $this->actingAs($assoc)->post(route('minha-area.video.entrar'), ['area' => 'plantao', 'assunto' => 'Prisão em flagrante'])->assertRedirect();
        $sala = Sala::where('area', 'plantao')->firstOrFail();
        $this->actingAs($financeiro)->getJson(route('video.fila'))->assertOk()->assertJsonPath('plantao.0.codigo', $sala->codigo);
        $this->actingAs($financeiro)->get(route('plantao.index'))->assertOk()->assertSee('aviso-chamada')->assertSee('Sair do plantão');

        // Atende e encerra: vira caso do plantão aguardando distribuição
        $video->atender($financeiro, $sala);
        $video->encerrar($financeiro, $sala->fresh(), 'atendente');
        $caso = Caso::where('video_sala_id', $sala->id)->firstOrFail();
        $this->assertSame('aguardando', $caso->status);
        $this->assertSame($a->id, $caso->associado_id);

        // Telefone registrado à mão
        $this->actingAs($financeiro)->post(route('plantao.registrar'), ['canal' => 'telefone', 'nome' => 'Fulano', 'assunto' => 'Acidente em serviço', 'urgente' => 1])->assertSessionHas('success');
        $tel = Caso::where('canal', 'telefone')->firstOrFail();

        // Quem atendeu não distribui; a Diretoria Administrativa distribui
        $this->actingAs($financeiro)->post(route('plantao.distribuir', $caso), ['destino_tipo' => 'advogado', 'advogado_id' => $advogado->id])->assertSessionHas('error');
        $this->actingAs($diretoraAdm)->post(route('plantao.distribuir', $caso), ['destino_tipo' => 'advogado', 'advogado_id' => $advogado->id, 'despacho' => 'Acompanhar a audiência de custódia'])->assertSessionHas('success');
        $caso->refresh();
        $this->assertSame('distribuido', $caso->status);
        $jur = \App\Models\Juridico\Caso::findOrFail($caso->juridico_caso_id);
        $this->assertTrue($jur->responsaveis()->whereKey($advogado->id)->exists());
        $this->assertTrue($jur->associados()->whereKey($a->id)->exists());

        $fin = ProtocoloUnidade::where('sigla', 'FIN')->firstOrFail();
        $this->actingAs($diretoraAdm)->post(route('plantao.distribuir', $tel), ['destino_tipo' => 'setor', 'setor_id' => $fin->id])->assertSessionHas('success');
        $proc = \App\Models\ProtocoloProcesso::findOrFail($tel->fresh()->protocolo_processo_id);
        $this->assertTrue($proc->abertoEm()->whereKey($fin->id)->exists(), 'processo chega ao setor de destino');

        // Escala montada e saída do plantão
        $this->actingAs($diretoraAdm)->post(route('plantao.escalar'), ['user_id' => $advogado->id, 'inicio' => now()->addDay()->setTime(18, 0)->format('Y-m-d H:i'), 'fim' => now()->addDays(2)->setTime(8, 0)->format('Y-m-d H:i')])->assertSessionHas('success');
        $this->actingAs($financeiro)->post(route('plantao.escalar'), ['user_id' => $advogado->id, 'inicio' => now()->format('Y-m-d H:i'), 'fim' => now()->addHour()->format('Y-m-d H:i')])->assertSessionHas('error');
        $this->actingAs($financeiro)->post(route('plantao.sair'));
        $this->assertFalse(app(PlantaoService::class)->deServico($financeiro));
        $this->assertSame(4, DB::table('auditorias')->where('evento', 'like', 'plantao_%')->whereIn('evento', ['plantao_entrou', 'plantao_caso', 'plantao_distribuido'])->count() >= 4 ? 4 : 0);
    }

    public function test_expediente(): void
    {
        $s = app(PlantaoService::class);
        $this->assertFalse($s->foraDoExpediente(\Illuminate\Support\Carbon::parse('2027-01-04 10:00'))); // segunda
        $this->assertTrue($s->foraDoExpediente(\Illuminate\Support\Carbon::parse('2027-01-04 17:00')));
        $this->assertTrue($s->foraDoExpediente(\Illuminate\Support\Carbon::parse('2027-01-09 10:00'))); // sábado

        // Feriados: nacionais, RN, Natal e os móveis (Páscoa 2027 = 28/03)
        $f = \App\Services\Plantao\Feriados::padrao(2027);
        foreach (['2027-02-08', '2027-02-09', '2027-03-26', '2027-05-27', '2027-01-06', '2027-10-03', '2027-11-20', '2027-11-21'] as $d) {
            $this->assertArrayHasKey($d, $f, $d);
        }
        // Pelo decreto de Natal, 7 de agosto não é feriado e São Pedro é só ponto facultativo
        $this->assertArrayNotHasKey('2027-08-07', $f);
        $this->assertArrayNotHasKey('2027-06-29', $f);
        $this->assertTrue($s->foraDoExpediente(\Illuminate\Support\Carbon::parse('2027-08-09 10:00')) === false);
        $this->assertTrue($s->foraDoExpediente(\Illuminate\Support\Carbon::parse('2027-03-26 10:00')), 'Paixão de Cristo');

        // A Diretoria Administrativa acrescenta um ponto facultativo e tira um feriado
        $dadm = $this->u(['membro_setor']);
        ProtocoloUnidade::where('sigla', 'DADM')->firstOrFail()->usuarios()->attach($dadm->id);
        $this->actingAs($dadm)->post(route('plantao.feriado'), ['data' => '2027-08-09', 'nome' => 'Ponto facultativo', 'sem_expediente' => 1])->assertSessionHas('success');
        $this->actingAs($dadm)->post(route('plantao.feriado'), ['data' => '2027-02-08', 'nome' => 'Expediente normal', 'sem_expediente' => 0])->assertSessionHas('success');
        $this->assertTrue($s->foraDoExpediente(\Illuminate\Support\Carbon::parse('2027-08-09 10:00')));
        $this->assertFalse($s->foraDoExpediente(\Illuminate\Support\Carbon::parse('2027-02-08 10:00')));
        $this->actingAs($dadm)->get(route('plantao.index', ['ano' => 2027]))->assertOk()->assertSee('Mártires de Cunhaú')->assertSee('a ASPRA trabalha');
    }
}
