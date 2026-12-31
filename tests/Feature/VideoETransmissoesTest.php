<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\User;
use App\Models\Video\Sala;
use App\Models\Video\Transmissao;
use App\Models\Whatsapp\Canal;
use App\Models\Whatsapp\Conversa;
use App\Services\Video\VideoService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Videoatendimento com sala de espera, gravação com consentimento, transmissões e posição na fila (25/12/2026) */
class VideoETransmissoesTest extends TestCase
{
    use RefreshDatabase;

    private function associado(string $nome, string $cpf): User
    {
        $a = Associado::forceCreate(['nome' => $nome, 'cpf' => $cpf]);
        $u = User::factory()->create(['associado_id' => $a->id, 'name' => $nome]);
        $u->assignRole('associado');

        return $u;
    }

    private function advogado(): User
    {
        $u = User::factory()->create(['name' => 'Dra. Advogada']);
        $u->assignRole('advogado');
        $u->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();

        return $u;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_sala_de_espera_mostra_posicao_e_advogada_atende(): void
    {
        $u1 = $this->associado('SD PRIMEIRO', '52998224725');
        $u2 = $this->associado('CB SEGUNDO', '11144477735');
        $this->actingAs($u1)->get(route('minha-area.video'))->assertOk()->assertSee('Entrar na sala de espera');
        $this->actingAs($u1)->post(route('minha-area.video.entrar'), ['area' => 'juridico', 'assunto' => 'promoção'])->assertRedirect();
        $this->travel(5)->seconds();
        $this->actingAs($u2)->post(route('minha-area.video.entrar'), ['area' => 'juridico']);
        $s1 = Sala::where('user_id', $u1->id)->first();
        $s2 = Sala::where('user_id', $u2->id)->first();

        $this->actingAs($u2)->getJson(route('video.estado', $s2))->assertJson(['status' => 'espera', 'na_frente' => 1]);
        $this->actingAs($u1)->getJson(route('video.estado', $s1))->assertJson(['na_frente' => 0]);
        // Outro associado não entra na sala dos outros
        $this->actingAs($u2)->get(route('video.sala', $s1))->assertForbidden();

        $adv = $this->advogado();
        $this->actingAs($adv)->get(route('video.painel'))->assertOk()->assertSee('SD PRIMEIRO')->assertSee('CB SEGUNDO');
        $this->actingAs($adv)->post(route('video.atender', $s1))->assertRedirect(route('video.sala', $s1));
        // Quem atende sem câmera ainda pede (e recebe) o vídeo do associado, e é avisado de que está sem câmera
        $this->actingAs($adv)->get(route('video.sala', $s1))->assertOk()->assertSee("addTransceiver('video', {direction: 'recvonly'})", false)->assertSee('v-sem-camera', false);
        $this->assertSame('em_andamento', $s1->fresh()->status);
        $this->actingAs($u2)->getJson(route('video.estado', $s2))->assertJson(['na_frente' => 0]); // andou a fila

        // Sinalização: associado avisa que está pronto, atendente manda a oferta
        $this->actingAs($u1)->postJson(route('video.sinal', $s1), ['tipo' => 'pronto'])->assertOk();
        $this->actingAs($adv)->getJson(route('video.estado', $s1))->assertJsonPath('sinais.0.tipo', 'pronto');
        $this->actingAs($adv)->postJson(route('video.sinal', $s1), ['tipo' => 'oferta', 'dados' => '{"type":"offer","sdp":"v=0"}'])->assertOk();
        $this->actingAs($u1)->getJson(route('video.estado', $s1))->assertJsonPath('sinais.0.tipo', 'oferta')->assertJsonPath('atendente', 'Dra. Advogada');

        // Setor que a pessoa não atende
        $fin = User::factory()->create();
        $fin->assignRole('financeiro');
        $this->actingAs($fin)->get(route('video.painel'))->assertRedirect();
    }

    public function test_gravacao_so_com_consentimento_e_associado_assiste_depois(): void
    {
        Storage::fake('documentos'); // SeaweedFS: não pode ficar no disco do contêiner
        $u = $this->associado('SD GRAVADO', '52998224725');
        $adv = $this->advogado();
        $s = app(VideoService::class)->entrarNaEspera($u, 'juridico', null);
        app(VideoService::class)->atender($adv, $s);

        // Sem o "concordo" do associado, nada é gravado
        $this->actingAs($adv)->post(route('video.pedaco', $s), ['pedaco' => UploadedFile::fake()->create('p.webm', 10, 'video/webm')])->assertStatus(409);
        $this->actingAs($adv)->postJson(route('video.gravar', $s))->assertOk();
        $this->actingAs($u)->getJson(route('video.estado', $s))->assertJsonPath('sinais.0.tipo', 'gravar');
        $this->actingAs($u)->postJson(route('video.consentimento', $s), ['aceito' => true])->assertOk();
        $this->assertNotNull($s->fresh()->consentimento_em);
        $this->assertDatabaseHas('auditorias', ['evento' => 'video_gravacao_autorizada']);

        $this->actingAs($adv)->post(route('video.pedaco', $s), ['pedaco' => UploadedFile::fake()->createWithContent('p.webm', 'primeira-')])->assertOk();
        $this->actingAs($adv)->post(route('video.pedaco', $s), ['pedaco' => UploadedFile::fake()->createWithContent('p.webm', 'segunda')])->assertOk();
        $this->assertSame(16, (int) $s->fresh()->gravacao_bytes);
        Storage::disk('documentos')->assertExists($s->fresh()->gravacao_arquivo . '/000002.webm');
        $this->actingAs($adv)->post(route('video.sair', $s))->assertRedirect();
        $s->refresh();
        $this->assertSame('encerrada', $s->status);
        $this->assertSame('gravada', $s->gravacao);

        $this->actingAs($u)->get(route('minha-area.video'))->assertSee('Assistir gravação');
        $this->assertSame('primeira-segunda', $this->actingAs($u)->get(route('video.gravacao', $s))->assertOk()->streamedContent());
        $outro = $this->associado('OUTRO', '11144477735');
        $this->actingAs($outro)->get(route('video.gravacao', $s))->assertNotFound();
    }

    public function test_parar_e_gravar_de_novo_pede_outra_autorizacao_e_guarda_as_duas_gravacoes(): void
    {
        $u = $this->associado('SD GRAVADO', '52998224725');
        $adv = $this->advogado();
        $s = app(VideoService::class)->entrarNaEspera($u, 'juridico', null);
        app(VideoService::class)->atender($adv, $s);
        $trecho = fn (string $texto, bool $inicio) => $this->actingAs($adv)->post(route('video.pedaco', $s),
            ['pedaco' => UploadedFile::fake()->createWithContent('p.webm', $texto)] + ($inicio ? ['inicio' => '1'] : []));
        $pedirEAceitar = function () use ($adv, $u, $s) {
            $this->actingAs($adv)->postJson(route('video.gravar', $s))->assertOk();
            $this->assertSame('pedida', $s->fresh()->gravacao);
            $this->actingAs($u)->postJson(route('video.consentimento', $s), ['aceito' => true])->assertOk();
        };

        $pedirEAceitar();
        $trecho('um-a|', true)->assertOk();
        $trecho('um-b', false)->assertOk();
        $this->actingAs($adv)->postJson(route('video.parar', $s))->assertOk();
        $this->assertSame('gravada', $s->fresh()->gravacao);

        // Novo pedido: sem a nova autorização não grava
        $this->actingAs($adv)->postJson(route('video.gravar', $s))->assertOk();
        $trecho('sem-autorizacao', true)->assertStatus(409);
        $this->actingAs($u)->postJson(route('video.consentimento', $s), ['aceito' => true])->assertOk();
        $trecho('dois-a|', true)->assertOk();

        // O associado sai com a gravação ligada: o trecho final ainda entra, mas só logo depois
        $this->actingAs($u)->post(route('video.sair', $s));
        $trecho('dois-final', false)->assertOk();
        $this->travel(2)->minutes();
        $trecho('tarde-demais', false)->assertStatus(409);

        $ver = fn (int $n) => $this->actingAs($u)->get(route('video.gravacao', [$s, 'n' => $n]));
        $this->assertSame('um-a|um-b', $ver(1)->assertOk()->streamedContent());
        $this->assertSame('dois-a|dois-final', $ver(2)->assertOk()->streamedContent());
        $ver(3)->assertNotFound();
        $this->actingAs($u)->get(route('minha-area.video'))->assertSee('Gravação 1')->assertSee('Gravação 2');
        $this->actingAs($adv)->get(route('video.painel'))->assertSee('Gravação 1')->assertSee('Gravação 2');
    }

    public function test_recusar_o_segundo_pedido_nao_esconde_a_primeira_gravacao(): void
    {
        $u = $this->associado('SD GRAVADO', '52998224725');
        $adv = $this->advogado();
        $s = app(VideoService::class)->entrarNaEspera($u, 'juridico', null);
        app(VideoService::class)->atender($adv, $s);
        $s->refresh()->update(['gravacao' => 'aceita']);
        // Gravação curta: parou antes de chegar o primeiro trecho
        $this->actingAs($adv)->postJson(route('video.parar', $s))->assertOk();
        $this->assertSame('nao', $s->fresh()->gravacao);
        $this->actingAs($adv)->post(route('video.pedaco', $s), ['pedaco' => UploadedFile::fake()->createWithContent('p.webm', 'curta'), 'inicio' => '1'])->assertOk();
        $this->assertSame('gravada', $s->fresh()->gravacao);

        $this->actingAs($adv)->postJson(route('video.gravar', $s))->assertOk();
        $this->actingAs($u)->postJson(route('video.consentimento', $s), ['aceito' => false])->assertOk();
        $this->actingAs($adv)->post(route('video.pedaco', $s), ['pedaco' => UploadedFile::fake()->createWithContent('p.webm', 'x')])->assertStatus(409);
        $this->actingAs($adv)->post(route('video.sair', $s));
        $this->actingAs($u)->get(route('minha-area.video'))->assertSee('Assistir gravação');
        $this->assertSame('curta', $this->actingAs($u)->get(route('video.gravacao', $s))->assertOk()->streamedContent());
    }

    public function test_associado_recusa_gravacao_e_equipe_chama_associado_pelo_cpf(): void
    {
        Queue::fake();
        $u = $this->associado('SD CHAMADO', '52998224725');
        $adv = $this->advogado();
        $this->actingAs($adv)->post(route('video.convidar'), ['cpf' => '529.982.247-25', 'area' => 'juridico', 'assunto' => 'audiência'])->assertRedirect();
        $s = Sala::firstOrFail();
        $this->assertSame('chamando', $s->status);
        $this->assertDatabaseHas('notificacoes', ['associado_id' => $u->associado_id, 'titulo' => 'Videoatendimento: a ASPRA está chamando você']);
        $this->actingAs($u)->get(route('minha-area.video'))->assertSee('A ASPRA está chamando você');
        $this->actingAs($u)->getJson(route('video.estado', $s))->assertJson(['status' => 'em_andamento']); // ele entrou

        $this->actingAs($adv)->postJson(route('video.gravar', $s));
        $this->actingAs($u)->postJson(route('video.consentimento', $s), ['aceito' => false]);
        $this->assertSame('recusada', $s->fresh()->gravacao);
        $this->actingAs($adv)->post(route('video.pedaco', $s), ['pedaco' => UploadedFile::fake()->create('p.webm', 10)])->assertStatus(409);
    }

    public function test_chamada_da_equipe_toca_na_tela_do_associado_enquanto_o_atendente_espera(): void
    {
        Queue::fake();
        $u = $this->associado('SD CHAMADO', '52998224725');
        $outro = $this->associado('CB VIZINHO', '11144477735');
        $adv = $this->advogado();
        $this->actingAs($u)->get(route('minha-area.video'))->assertOk()->assertSee('id="aviso-chamada"', false)->assertDontSee('id="aviso-chamada-fila"', false);
        $this->actingAs($u)->getJson(route('video.para-mim'))->assertOk()->assertExactJson(['chamadas' => [], 'reunioes' => []]);

        $this->actingAs($adv)->post(route('video.convidar'), ['cpf' => '52998224725', 'area' => 'juridico', 'assunto' => 'audiência']);
        $s = Sala::firstOrFail();
        $this->actingAs($u)->getJson(route('video.para-mim'))->assertExactJson(['chamadas' => [
            ['codigo' => $s->codigo, 'nome' => 'Dra. Advogada', 'setor' => 'Jurídico', 'assunto' => 'audiência']], 'reunioes' => []]);
        $this->actingAs($outro)->getJson(route('video.para-mim'))->assertJsonCount(0, 'chamadas');
        $this->actingAs($adv)->getJson(route('video.para-mim'))->assertJsonCount(0, 'chamadas'); // quem chamou não ouve a própria chamada

        // Continua tocando com o atendente na sala; para quando ele sai da página e volta se ele voltar
        $this->travel(5)->minutes();
        $this->actingAs($u)->getJson(route('video.para-mim'))->assertJsonCount(0, 'chamadas');
        $this->actingAs($adv)->getJson(route('video.estado', $s))->assertJson(['status' => 'chamando']);
        $this->actingAs($u)->getJson(route('video.para-mim'))->assertJsonCount(1, 'chamadas');
        $s->update(['user_id' => null]); // conta criada depois da chamada: vale a ficha
        $this->actingAs($u)->getJson(route('video.para-mim'))->assertJsonCount(1, 'chamadas');

        $this->actingAs($u)->get(route('video.sala', $s))->assertOk()->assertDontSee('id="aviso-chamada"', false);
        $this->actingAs($u)->getJson(route('video.estado', $s))->assertJson(['status' => 'em_andamento']);
        $this->actingAs($u)->getJson(route('video.para-mim'))->assertJsonCount(0, 'chamadas');

        // Quem é da equipe e também associado recebe as duas coisas
        $adv->forceFill(['associado_id' => $outro->associado_id])->save();
        $this->actingAs($adv)->get(route('video.painel'))->assertOk()->assertSee('id="aviso-chamada-fila"', false)
            ->assertSee(json_encode(route('video.para-mim')), false)->assertSee(json_encode(route('video.fila')), false);
    }

    public function test_transmissao_para_associados_registra_presenca_e_aberta_tem_pagina_publica(): void
    {
        Queue::fake();
        $pres = User::factory()->create();
        $pres->assignRole('presidente');
        $pres->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($pres)->post(route('transmissoes.store'), ['titulo' => 'Assembleia Geral Ordinária', 'tipo' => 'assembleia', 'publico' => 'associados',
            'inicio_previsto' => now()->addHour()->format('Y-m-d H:i'), 'link_ao_vivo' => 'https://www.youtube.com/live/abcdefghijk', 'lista_presenca' => '1'])->assertSessionHas('success');
        $t = Transmissao::firstOrFail();
        $t->update(['status' => 'ao_vivo']);

        $u = $this->associado('SGT ASSISTE', '52998224725');
        $this->actingAs($u)->get(route('minha-area.transmissoes'))->assertOk()->assertSee('Assembleia Geral Ordinária');
        // Primeiro o aviso: a presença só é registrada depois que o associado confirma que está ciente
        $this->actingAs($u)->get(route('minha-area.transmissao', $t))->assertOk()->assertSee('a sua presença será registrada pelo sistema', false)->assertDontSee('youtube-nocookie.com/embed/abcdefghijk');
        $this->assertDatabaseMissing('transmissao_presencas', ['transmissao_id' => $t->id, 'user_id' => $u->id]);
        $this->actingAs($u)->post(route('minha-area.transmissao.entrar', $t), ['ciente' => '1'])->assertRedirect();
        $this->actingAs($u)->get(route('minha-area.transmissao', $t))->assertOk()->assertSee('youtube-nocookie.com/embed/abcdefghijk')->assertSee('Código');
        $this->assertDatabaseHas('transmissao_presencas', ['transmissao_id' => $t->id, 'user_id' => $u->id]);
        $this->actingAs($pres)->get(route('transmissoes.presencas', $t))->assertOk()->assertSee('SGT ASSISTE');
        $this->actingAs($pres)->post(route('transmissoes.avisar', $t))->assertSessionHas('success');

        auth()->logout();
        $this->get(route('transmissao.publica', $t))->assertNotFound(); // só associados
        $t->update(['publico' => 'aberto']);
        $this->get(route('transmissao.publica', $t))->assertOk()->assertSee('Assembleia Geral Ordinária');
    }

    public function test_whatsapp_e_chat_mostram_quantas_pessoas_estao_na_frente(): void
    {
        Queue::fake();
        $canal = Canal::where('tipo', 'site')->firstOrFail();
        $canal->update(['hora_inicio' => null, 'hora_fim' => null, 'dias' => '1,2,3,4,5,6,7']);
        $opcao = (string) $canal->filas()->orderBy('wpp_canal_fila.opcao')->first()->pivot->opcao;
        $tokens = [];
        foreach (['Ana Maria Souza', 'Bruno Lima Costa'] as $i => $nome) {
            $r = $this->postJson(route('chat.iniciar'), ['nome' => $nome, 'chamar_de' => explode(' ', $nome)[0], 'cpf' => ['111.444.777-35', '529.982.247-25'][$i], 'mensagem' => 'oi', 'aceite' => '1']);
            $tokens[] = $r->json('token');
            $this->travel(2)->seconds();
            $this->postJson(route('chat.enviar', $tokens[$i]), ['texto' => $opcao]);
        }
        $this->getJson(route('chat.mensagens', $tokens[1]))->assertJson(['status' => 'fila', 'na_frente' => 1])->assertSee('1 pessoa na sua frente');
        $this->getJson(route('chat.mensagens', $tokens[0]))->assertJson(['na_frente' => 0]);
        $ultima = Conversa::where('token', $tokens[1])->first()->mensagens()->where('direcao', 'saida')->reorder('id', 'desc')->value('texto');
        $this->assertStringContainsString('Há 1 pessoa na sua frente', $ultima);
    }
}
