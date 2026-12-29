<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\Auditoria;
use App\Models\Reuniao\Reuniao;
use App\Models\User;
use App\Models\Video\Sala;
use App\Services\Video\GravacaoService;
use App\Services\Video\VideoService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Exclusão das gravações de videoatendimento e de reunião, e aviso quando o vídeo não está mais no armazenamento */
class ExcluirGravacaoTest extends TestCase
{
    use RefreshDatabase;

    private User $pres;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('documentos');
        $this->pres = $this->usuario('presidente', 'Presidente Teste');
    }

    private function usuario(string $perfil, string $nome, array $extra = []): User
    {
        $u = User::factory()->create($extra + ['name' => $nome, 'two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
        $u->assignRole($perfil);

        return $u;
    }

    /** Duas gravações: partes 1-2 ("um|dois") e parte 3 ("tres") */
    private function gravar(Sala|Reuniao $de): void
    {
        foreach (['um|', 'dois', 'tres'] as $i => $t) {
            Storage::disk('documentos')->put('gravacoes/x/' . VideoService::nomeParte($i + 1), $t);
        }
        $de->update(['gravacao' => 'gravada', 'gravacao_arquivo' => 'gravacoes/x', 'gravacao_partes' => 3, 'gravacao_bytes' => 11,
            'gravacoes' => [['parte' => 1, 'em' => '2026-12-27 13:00:00'], ['parte' => 3, 'em' => '2026-12-27 13:10:00']]]);
    }

    private function sala(): Sala
    {
        $a = Associado::forceCreate(['nome' => 'SD FULANO', 'cpf' => '52998224725']);
        $dono = $this->usuario('associado', 'SD FULANO', ['associado_id' => $a->id]);
        $s = Sala::forceCreate(['codigo' => 'sala-teste', 'area' => 'juridico', 'user_id' => $dono->id, 'associado_id' => $a->id, 'status' => 'encerrada',
            'entrou_espera_em' => now(), 'iniciada_em' => now()->subHour(), 'encerrada_em' => now()->subMinutes(30)]);
        $this->gravar($s);

        return $s;
    }

    private function reuniao(array $d = []): Reuniao
    {
        $r = Reuniao::forceCreate($d + ['codigo' => 'reuniao-teste', 'titulo' => 'Diretoria', 'tipo' => 'diretoria', 'modo' => 'sistema', 'status' => 'encerrada',
            'criada_por' => $this->pres->id, 'inicio_previsto' => now(), 'encerrada_em' => now()]);
        $this->gravar($r);

        return $r;
    }

    public function test_presidencia_exclui_uma_gravacao_do_atendimento_e_a_outra_continua(): void
    {
        $s = $this->sala();
        $dono = User::find($s->user_id);
        $adv = $this->usuario('advogado', 'Dra. Advogada', ['oab' => '1', 'oab_uf' => 'RN']);
        $url = route('video.gravacao.excluir', [$s, 1]);

        // Quem atende e o próprio associado assistem, mas não excluem
        $this->actingAs($adv)->delete($url, ['motivo' => 'pedido do associado'])->assertForbidden();
        $this->actingAs($adv)->get(route('video.painel'))->assertOk()->assertSee('Gravação 1')->assertDontSee($url)->assertDontSee('Espaço das gravações');
        $this->actingAs($dono)->delete($url, ['motivo' => 'pedido do associado']);
        $this->assertCount(3, Storage::disk('documentos')->files('gravacoes/x'));

        $this->actingAs($this->pres)->get(route('video.painel'))->assertOk()->assertSee($url)->assertSee('Espaço das gravações');
        $this->actingAs($this->pres)->delete($url, ['motivo' => ''])->assertSessionHasErrors('motivo');
        $this->actingAs($this->pres)->delete($url, ['motivo' => 'pedido do associado'])->assertRedirect(route('video.painel'))->assertSessionHas('success');

        $this->assertSame(['gravacoes/x/000003.webm'], Storage::disk('documentos')->files('gravacoes/x'));
        $s->refresh();
        $this->assertSame(4, (int) $s->gravacao_bytes);
        $this->assertTrue($s->temGravacaoGuardada());
        $this->assertSame('tres', $this->actingAs($dono)->get(route('video.gravacao', [$s, 'n' => 2]))->assertOk()->streamedContent());

        // O associado vê que foi excluída, sem o motivo nem o nome de quem excluiu; a equipe vê tudo
        $this->actingAs($dono)->get(route('video.gravacao', [$s, 'n' => 1]))->assertNotFound()->assertSee('Gravação excluída')->assertDontSee('pedido do associado')->assertDontSee('Presidente Teste');
        $this->actingAs($adv)->get(route('video.gravacao', [$s, 'n' => 1]))->assertNotFound()->assertSee('pedido do associado')->assertSee('Presidente Teste');
        $this->actingAs($dono)->get(route('minha-area.video'))->assertOk()->assertSee('Gravação 1 excluída em')->assertSee('Gravação 2');

        $a = Auditoria::where('evento', 'gravacao_excluida')->sole();
        $this->assertSame([$this->pres->id, 'Sala', $s->id, 'pedido do associado'], [$a->user_id, $a->recurso_tipo, (int) $a->recurso_id, $a->depois['motivo']]);
        $this->assertStringContainsString('sala-teste', Auditoria::where('evento', 'video_gravacao_assistida')->firstOrFail()->recurso_descricao);

        // Duas vezes não
        $this->actingAs($this->pres)->delete($url, ['motivo' => 'de novo'])->assertSessionHas('error');
        $this->assertSame(1, Auditoria::where('evento', 'gravacao_excluida')->count());
    }

    public function test_video_apagado_direto_no_armazenamento_mostra_aviso_e_da_para_dar_baixa(): void
    {
        $s = $this->sala();
        $dono = User::find($s->user_id);
        Storage::disk('documentos')->deleteDirectory('gravacoes/x');

        $this->actingAs($dono)->get(route('video.gravacao', $s))->assertNotFound()->assertSee('Gravação não encontrada')->assertDontSee('Dar baixa');
        $this->actingAs($this->pres)->get(route('video.gravacao', $s))->assertNotFound()->assertSee('Gravação não encontrada')->assertSee('Dar baixa');
        $this->assertSame(0, Auditoria::where('evento', 'video_gravacao_assistida')->count(), 'ninguém assistiu');
        foreach ([1, 2] as $n) {
            $this->actingAs($this->pres)->delete(route('video.gravacao.excluir', [$s, $n]), ['motivo' => 'apagada no SeaweedFS'])->assertSessionHas('success');
        }
        $s->refresh();
        $this->assertFalse($s->temGravacaoGuardada());
        $this->assertSame(0, (int) $s->gravacao_bytes);

        // Falta só um trecho do meio: o resto ainda abre
        $r = $this->reuniao();
        Storage::disk('documentos')->delete('gravacoes/x/000002.webm');
        $this->assertSame('um|', $this->actingAs($this->pres)->get(route('reunioes.gravacao', $r))->assertOk()->streamedContent());
    }

    public function test_reuniao_so_a_presidencia_exclui_e_o_resto_da_reuniao_fica(): void
    {
        $mod = $this->usuario('moderador', 'Quem marcou');
        $r = $this->reuniao(['criada_por' => $mod->id, 'ata' => 'Ata da reunião']);
        $this->actingAs($mod)->get(route('reunioes.show', $r))->assertOk()->assertSee('Gravação 1')->assertDontSee(route('reunioes.gravacao.excluir', [$r, 1]));
        $this->actingAs($mod)->delete(route('reunioes.gravacao.excluir', [$r, 1]), ['motivo' => 'não quero mais'])->assertForbidden();
        $this->actingAs($this->pres)->get(route('reunioes.show', $r))->assertOk()->assertSee(route('reunioes.gravacao.excluir', [$r, 1]));
        $this->actingAs($this->pres)->get(route('reunioes.index'))->assertOk()->assertSee('Espaço das gravações');
        foreach ([1, 2] as $n) {
            $this->actingAs($this->pres)->delete(route('reunioes.gravacao.excluir', [$r, $n]), ['motivo' => 'prazo decidido'])->assertRedirect(route('reunioes.show', $r))->assertSessionHas('success');
        }
        $this->assertSame([], Storage::disk('documentos')->allFiles());
        $this->assertSame('Ata da reunião', $r->fresh()->ata);
        $this->actingAs($this->pres)->get(route('reunioes.relatorio', $r))->assertOk()->assertSee('A gravação foi excluída depois');
    }

    public function test_atendimento_privado_so_quem_marcou_e_nunca_durante_a_gravacao(): void
    {
        $prof = $this->usuario('user', 'Psicóloga');
        $r = $this->reuniao(['tipo' => 'saude', 'criada_por' => $prof->id]);
        $s = app(GravacaoService::class);
        $this->assertFalse($s->podeExcluir($this->pres, $r));
        $this->assertTrue($s->podeExcluir($prof, $r));
        $this->actingAs($this->pres)->delete(route('reunioes.gravacao.excluir', [$r, 1]), ['motivo' => 'qualquer um'])->assertForbidden();

        $r->update(['tipo' => 'diretoria', 'gravacao' => 'gravando']);
        $this->actingAs($this->pres)->delete(route('reunioes.gravacao.excluir', [$r, 1]), ['motivo' => 'cedo demais'])->assertSessionHas('error');
        $r->update(['gravacao' => 'gravada', 'gravacao_parada_em' => now()]); // o trecho final ainda pode chegar
        $this->actingAs($this->pres)->delete(route('reunioes.gravacao.excluir', [$r, 1]), ['motivo' => 'cedo demais'])->assertSessionHas('error');
        $this->assertCount(3, Storage::disk('documentos')->files('gravacoes/x'));
        $this->travel(2)->minutes();
        $this->actingAs($this->pres)->delete(route('reunioes.gravacao.excluir', [$r, 1]), ['motivo' => 'agora pode'])->assertSessionHas('success');
    }
}
