<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\DiretoriaMembro;
use App\Models\Notificacao;
use App\Models\ProtocoloUnidade;
use App\Models\PushInscricao;
use App\Models\User;
use App\Services\App\WebPush;
use App\Services\Protocolo\SetoresPorCargoService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** App no celular (notificações Web Push) e conta pessoal de quem tem o cargo em outra conta (25/12/2026) */
class AppCelularTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_criptografia_igual_ao_exemplo_oficial_rfc_8291(): void
    {
        $efemera = ['d' => WebPush::deB64('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw'), 'pub' => WebPush::deB64('BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8')];
        $saida = WebPush::criptografar('When I grow up, I want to be a watermelon', 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4', 'BTBZMqHH6r4Tts7J_aSIgg', $efemera, WebPush::deB64('DGv6ra1nlYgDCS1FRnbzlw'));
        $this->assertSame('DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN', WebPush::b64($saida));
    }

    public function test_assinatura_vapid_confere_com_a_chave_publica(): void
    {
        $c = WebPush::gerarChaves();
        $v = (new WebPush($c['publica'], $c['privada'], 'mailto:t@t.t'))->vapid('https://fcm.googleapis.com/fcm/send/x');
        preg_match('/t=([^,]+), k=(.+)$/', $v, $m);
        [$h, $b, $s] = explode('.', $m[1]);
        $this->assertSame($c['publica'], $m[2]);
        $this->assertSame('https://fcm.googleapis.com', json_decode(WebPush::deB64($b), true)['aud']);
        $raw = WebPush::deB64($s);
        $int = fn ($x) => (ord(ltrim($x, "\0")[0]) > 127 ? "\0" : '') . ltrim($x, "\0");
        [$r, $ss] = [$int(substr($raw, 0, 32)), $int(substr($raw, 32))];
        $der = "\x30" . chr(4 + strlen($r) + strlen($ss)) . "\x02" . chr(strlen($r)) . $r . "\x02" . chr(strlen($ss)) . $ss;
        $this->assertSame(1, openssl_verify("{$h}.{$b}", $der, WebPush::pemPublica(WebPush::deB64($c['publica'])), OPENSSL_ALGO_SHA256));
    }

    public function test_associado_ativa_o_aparelho_e_aviso_chega_como_notificacao(): void
    {
        $c = WebPush::gerarChaves();
        config(['services.webpush.publica' => $c['publica'], 'services.webpush.privada' => $c['privada']]);
        Http::fake(['https://push.exemplo.test/*' => Http::response('', 201), 'https://vencida.exemplo.test/*' => Http::response('', 410)]);
        $a = Associado::forceCreate(['nome' => 'CB APP', 'cpf' => '52998224725', 'aviso_whatsapp' => false, 'aviso_email' => false]);
        $u = User::factory()->create(['associado_id' => $a->id]);
        $u->assignRole('associado');
        $aparelho = WebPush::gerarChaves(); // simula a chave do navegador do celular

        $this->actingAs($u)->get(route('minha-area.avisos'))->assertOk()->assertSee('Notificações no celular')->assertSee($c['publica']);
        foreach (['https://push.exemplo.test/abc', 'https://vencida.exemplo.test/def'] as $endpoint) {
            $this->actingAs($u)->postJson(route('app.notificacoes.inscrever'), ['endpoint' => $endpoint, 'keys' => ['p256dh' => $aparelho['publica'], 'auth' => WebPush::b64(random_bytes(16))]])->assertOk();
        }
        $this->assertSame(2, PushInscricao::count());

        $n = Notificacao::create(['associado_id' => $a->id, 'titulo' => 'Guia autorizada', 'mensagem' => 'Sua guia da MULTIFAM foi autorizada.', 'lida' => false]);
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://push.exemplo.test/') && $r->header('Content-Encoding')[0] === 'aes128gcm' && str_starts_with($r->header('Authorization')[0], 'vapid t='));
        $this->assertNotNull($n->fresh()->app_em);
        $this->assertSame(1, PushInscricao::count(), 'aparelho que desinstalou (410) sai da lista');

        // Desligou a notificação no celular: não manda
        $this->actingAs($u)->put(route('minha-area.avisos.salvar'), [])->assertSessionHas('success');
        Http::fake();
        Notificacao::create(['associado_id' => $a->id, 'titulo' => 'Outro', 'mensagem' => 'x', 'lida' => false]);
        Http::assertNothingSent();
    }

    public function test_equipe_do_setor_recebe_a_chamada_por_video_no_celular(): void
    {
        $c = WebPush::gerarChaves();
        config(['services.webpush.publica' => $c['publica'], 'services.webpush.privada' => $c['privada']]);
        Http::fake(['*' => Http::response('', 201)]);
        $pessoa = function (string $papel, array $extra = []) {
            $u = User::factory()->create($extra + ['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()]);
            $u->assignRole($papel);
            $k = WebPush::gerarChaves();
            app(\App\Services\App\NotificacaoCelular::class)->inscrever($u, ['endpoint' => "https://push.exemplo.test/{$papel}", 'keys' => ['p256dh' => $k['publica'], 'auth' => WebPush::b64(random_bytes(16))]], null);

            return $u;
        };
        $adv = $pessoa('advogado');
        $pessoa('financeiro'); // não atende o Jurídico
        $a = Associado::forceCreate(['nome' => 'CB CHAMANDO', 'cpf' => '52998224725']);
        $assoc = $pessoa('associado', ['associado_id' => $a->id]);

        $this->actingAs($assoc)->post(route('minha-area.video.entrar'), ['area' => 'juridico', 'assunto' => 'assunto reservado'])->assertRedirect();
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->url() === 'https://push.exemplo.test/advogado' && $r->header('Urgency')[0] === 'high' && $r->header('TTL')[0] === '120');

        // Sair e entrar de novo em seguida não repete o aviso; depois de atendido, também não avisa
        \App\Models\Video\Sala::query()->update(['status' => 'encerrada']);
        $this->actingAs($assoc)->post(route('minha-area.video.entrar'), ['area' => 'juridico']);
        Http::assertSentCount(1);
        $s = \App\Models\Video\Sala::latest('id')->first();
        app(\App\Services\Video\VideoService::class)->atender($adv, $s);
        \App\Jobs\AvisarEquipeDaChamada::dispatchSync($s->id);
        Http::assertSentCount(1);

        $this->actingAs($adv)->get(route('video.painel'))->assertOk()->assertSee('receber as chamadas por vídeo');

        // A equipe chama o associado: também chega com urgência, e o aviso comum continua normal
        \App\Models\Video\Sala::query()->update(['status' => 'encerrada']);
        $this->actingAs($adv)->post(route('video.convidar'), ['cpf' => '52998224725', 'area' => 'juridico'])->assertRedirect();
        Http::assertSent(fn ($r) => $r->url() === 'https://push.exemplo.test/associado' && $r->header('Urgency')[0] === 'high' && $r->header('TTL')[0] === '86400');
        Http::assertSentCount(2);
        \App\Models\Notificacao::create(['associado_id' => $a->id, 'titulo' => 'Aviso comum', 'mensagem' => 'x', 'lida' => false]);
        Http::assertSent(fn ($r) => $r->url() === 'https://push.exemplo.test/associado' && $r->header('Urgency')[0] === 'normal');
    }

    public function test_conta_pessoal_do_presidente_nao_recebe_setor_pelo_cargo(): void
    {
        $a = Associado::forceCreate(['nome' => 'PRESIDENTE TESTE', 'cpf' => '52998224725']);
        $pessoal = User::factory()->create(['associado_id' => $a->id, 'email' => 'pessoal@teste']);
        $pessoal->assignRole('associado');
        $funcao = DB::table('diretoria_funcoes')->insertGetId(['nome' => 'Presidente Teste', 'descricao' => 'Presidente', 'created_at' => now(), 'updated_at' => now()]);
        $pres = ProtocoloUnidade::where('sigla', 'PRES')->firstOrFail();
        $pres->update(['cargos' => [$funcao]]);
        DiretoriaMembro::forceCreate(['associado_id' => $a->id, 'diretoria_funcoes_id' => $funcao, 'ativo' => true]);

        app(SetoresPorCargoService::class)->sincronizar();
        $this->assertTrue($pessoal->unidadesProtocolo()->where('sigla', 'PRES')->exists());

        $presidente = User::factory()->create();
        $presidente->assignRole('presidente');
        $presidente->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($presidente)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('usuarios.cargoEmOutraConta', $pessoal))->assertSessionHas('success');
        $pessoal->refresh();
        $this->assertTrue($pessoal->cargo_em_outra_conta);
        $this->assertFalse($pessoal->unidadesProtocolo()->exists());
        $this->assertFalse($pessoal->hasRole('membro_setor'));

        // A Presidência ainda pode dar um setor à mão a essa conta
        $sec = ProtocoloUnidade::where('sigla', 'SEC')->firstOrFail();
        $sec->usuarios()->attach($pessoal->id);
        app(SetoresPorCargoService::class)->sincronizar();
        $this->assertTrue($pessoal->unidadesProtocolo()->where('sigla', 'SEC')->exists());
        $this->assertFalse($pessoal->unidadesProtocolo()->where('sigla', 'PRES')->exists());
    }

    public function test_comissao_e_comissao_eleitoral_entram_na_tela_deles(): void
    {
        $c = User::factory()->create();
        $c->assignRole('comissao');
        $this->actingAs($c)->get('/dashboard')->assertRedirect(route('protocolo.index'));
        $e = User::factory()->create();
        $e->assignRole('comissao_eleitoral');
        $e->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($e)->get('/dashboard')->assertRedirect(route('votacao.gestao.index'));
    }
}
