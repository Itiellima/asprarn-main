<?php

namespace Tests\Feature;

use App\Jobs\EnviarMensagemWhatsapp;
use App\Models\User;
use App\Models\Whatsapp\Canal;
use App\Models\Whatsapp\Configuracao;
use App\Models\Whatsapp\Conversa;
use App\Models\Whatsapp\Fila;
use App\Models\Whatsapp\Mensagem;
use App\Services\Whatsapp\ArquivoAtendimento;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArquivosWhatsappTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private User $maria;
    private User $outro;
    private Conversa $c;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('documentos');
        config(['services.n8n.token' => 'segredo', 'services.n8n.webhook_whatsapp' => 'https://n8n.teste/webhook/wpp']);
        $this->maria = User::factory()->create(['name' => 'Maria']);
        $this->maria->assignRole('financeiro');
        $this->outro = User::factory()->create();
        $this->outro->assignRole('financeiro');
        $fila = Fila::where('nome', 'Financeiro')->first();
        $fila->atendentes()->attach($this->maria->id);
        $this->c = Conversa::create(['ano' => 2026, 'sequencial' => 1, 'numero' => 'ATD-000001/2026', 'canal_id' => Canal::where('instancia', 'AspraAdm')->value('id'),
            'telefone' => '5584999990000', 'fila_id' => $fila->id, 'status' => 'atendimento', 'atendente_id' => $this->maria->id, 'ultima_mensagem_em' => now()]);
    }

    private function chega(array $dados)
    {
        return $this->withHeaders(['x-api-key' => 'segredo'])->postJson('/api/whatsapp/entrada', $dados + ['instancia' => 'AspraAdm', 'numero' => '5584999990000']);
    }

    private function url(string $fim): string
    {
        return "/atendimento-whatsapp/conversas/{$this->c->id}/{$fim}";
    }

    /** Começo de um arquivo webm (o que o navegador grava) */
    private function webm(): string
    {
        return hex2bin('1a45dfa39f4286810142f7810142f2810442f381084282847765626d42878104428581021853806701ffffffffffffff') . str_repeat("\0", 200);
    }

    public function test_foto_recebida_fica_no_disco_privado_e_so_abre_para_o_setor(): void
    {
        $this->chega(['id' => 'f1', 'texto' => 'Meu contracheque', 'midia_tipo' => 'imagem', 'arquivo' => ['base64' => self::PNG]])->assertOk()->assertJson(['status' => 'ok']);
        $m = Mensagem::where('direcao', 'entrada')->firstOrFail();
        $this->assertSame(['imagem', 'image/png', 'foto.png', null], [$m->arquivo_tipo, $m->arquivo_mime, $m->arquivo_nome, $m->arquivo_aviso]);
        Storage::disk('documentos')->assertExists($m->arquivo_caminho);

        $this->actingAs($this->maria)->get("/atendimento-whatsapp/conversas/{$this->c->id}")->assertOk()->assertSee('<img', false)->assertSee('Guardar');
        $r = $this->actingAs($this->maria)->get($this->url("arquivos/{$m->id}"))->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline', $r->headers->get('Content-Disposition'));
        $this->assertStringContainsString('private', $r->headers->get('Cache-Control'));

        $this->actingAs($this->outro)->get($this->url("arquivos/{$m->id}"))->assertForbidden();
        // Pela conversa de outra pessoa não abre
        $d = $this->c->replicate()->fill(['sequencial' => 2, 'numero' => 'ATD-000002/2026', 'telefone' => '5584988880000']);
        $d->save();
        $this->actingAs($this->maria)->get("/atendimento-whatsapp/conversas/{$d->id}/arquivos/{$m->id}")->assertNotFound();
        auth()->logout();
        $this->get($this->url("arquivos/{$m->id}"))->assertRedirect('/login');
    }

    public function test_arquivo_recusado_nao_impede_a_mensagem(): void
    {
        $casos = [
            'nao aceito' => ['documento', ['base64' => base64_encode("MZ\x90\x00programa"), 'nome' => 'boleto.pdf'], 'não aceito'],
            'html' => ['documento', ['base64' => base64_encode('<html><script>1</script></html>'), 'nome' => 'a.html'], 'não aceito'],
            'video' => ['vídeo', null, 'vídeos não são trazidos'],
            'falhou' => ['áudio', ['motivo' => 'a Evolution não entregou'], 'a Evolution não entregou'],
            'grande' => ['imagem', ['base64' => str_repeat('A', 14 * 1024 * 1024)], 'maior que 10 MB'],
        ];
        foreach ($casos as $id => [$tipo, $arquivo, $aviso]) {
            $this->chega(['id' => $id, 'midia_tipo' => $tipo, 'arquivo' => $arquivo])->assertJson(['status' => 'ok']);
            $m = Mensagem::where('externo_id', $id)->firstOrFail();
            $this->assertStringContainsString($aviso, $m->arquivo_aviso, $id);
            $this->assertNull($m->arquivo_caminho);
        }
        $this->assertSame([], Storage::disk('documentos')->allFiles());

        // Fluxo antigo do n8n: o aviso já vem no texto, não repete
        $this->chega(['id' => 'antigo', 'midia_tipo' => 'áudio', 'texto' => '[Enviou áudio: ver no celular]']);
        $this->assertNull(Mensagem::where('externo_id', 'antigo')->first()->arquivo_aviso);
        // Repetida: não grava o arquivo outra vez
        $this->chega(['id' => 'antigo', 'midia_tipo' => 'imagem', 'arquivo' => ['base64' => self::PNG]])->assertJson(['status' => 'ignorada']);
        $this->assertSame([], Storage::disk('documentos')->allFiles());
    }

    public function test_atendente_envia_foto_com_legenda_e_audio_gravado(): void
    {
        Http::fake(['n8n.teste/*' => Http::response(['id' => 'w1', 'arquivo' => true])]);
        $foto = UploadedFile::fake()->createWithContent('recibo.png', base64_decode(self::PNG));
        $this->actingAs($this->maria)->post($this->url('responder'), ['texto' => 'Segue', 'arquivo' => $foto])->assertRedirect()->assertSessionHasNoErrors();
        $m = Mensagem::where('direcao', 'saida')->firstOrFail();
        $this->assertSame(['Segue', 'imagem', 'recibo.png', 'enviada', 'w1'], [$m->texto, $m->arquivo_tipo, $m->arquivo_nome, $m->envio, $m->externo_id]);
        Http::assertSent(fn ($r) => $r['tipo'] === 'imagem' && $r['arquivo']['base64'] === self::PNG && $r['mensagem'] === "*Maria – Financeiro*\nSegue");

        // Áudio: o texto vai antes, separado
        $som = UploadedFile::fake()->createWithContent('audio.webm', $this->webm());
        $this->actingAs($this->maria)->post($this->url('responder'), ['texto' => 'Ouça', 'arquivo' => $som, 'gravado' => 1])->assertSessionHasNoErrors()->assertSessionMissing('error');
        [$texto, $audio] = Mensagem::where('direcao', 'saida')->where('id', '>', $m->id)->get()->all();
        $this->assertSame(['Ouça', null], [$texto->texto, $texto->arquivo_tipo]);
        $this->assertSame([null, 'audio', 'audio/webm'], [$audio->texto, $audio->arquivo_tipo, $audio->arquivo_mime]);
        $this->actingAs($this->maria)->get("/atendimento-whatsapp/conversas/{$this->c->id}")->assertSee('<audio controls', false);
    }

    public function test_recusa_tipo_errado_vazio_e_chat_do_site(): void
    {
        Queue::fake();
        $envia = fn (array $d) => $this->actingAs($this->maria)->post($this->url('responder'), $d);
        $envia(['arquivo' => UploadedFile::fake()->createWithContent('nota.pdf', "MZ\x90\x00x")])->assertSessionHas('error');
        $envia(['arquivo' => UploadedFile::fake()->createWithContent('video.webm', $this->webm())])->assertSessionHas('error'); // vídeo, não gravação de áudio
        $envia([])->assertSessionHasErrors('texto');
        $envia(['arquivo' => UploadedFile::fake()->create('grande.pdf', 10241)])->assertSessionHasErrors('arquivo');
        $this->c->update(['origem' => 'site']);
        $envia(['arquivo' => UploadedFile::fake()->createWithContent('a.png', base64_decode(self::PNG))])->assertSessionHas('error');
        $this->assertSame(0, Mensagem::where('direcao', 'saida')->count());
        $this->assertSame([], Storage::disk('documentos')->allFiles());
        Queue::assertNotPushed(EnviarMensagemWhatsapp::class);
    }

    public function test_fluxo_antigo_do_n8n_que_ignora_o_arquivo_aparece_como_falha(): void
    {
        Http::fake(['n8n.teste/*' => Http::response(['id' => 'w1'])]);
        $this->actingAs($this->maria)->post($this->url('responder'), ['arquivo' => UploadedFile::fake()->createWithContent('a.png', base64_decode(self::PNG))]);
        $this->assertSame('falhou', Mensagem::where('direcao', 'saida')->firstOrFail()->envio);
        Http::assertSentCount(1);
    }

    public function test_limpeza_apaga_no_prazo_e_poupa_guardados_e_abertos(): void
    {
        $s = app(ArquivoAtendimento::class);
        $nova = function () use ($s) {
            $b = base64_decode(self::PNG);

            return $this->c->mensagens()->create(['direcao' => 'entrada', 'texto' => 'oi'] + $s->guardar($b, $s->identificar($b, null), null));
        };
        [$vai, $fica] = [$nova(), $nova()];
        $this->actingAs($this->outro)->post($this->url("arquivos/{$fica->id}/guardar"))->assertSessionHas('error');
        $this->actingAs($this->maria)->post($this->url("arquivos/{$fica->id}/guardar"))->assertSessionHas('success');

        $this->assertSame(0, $s->limpar(), 'atendimento aberto');
        $this->c->update(['status' => 'encerrada', 'encerrada_em' => now()->subDays(89)]);
        $this->assertSame(0, $s->limpar(), 'dentro do prazo');
        $this->c->update(['encerrada_em' => now()->subDays(91)]);
        Configuracao::atual()->update(['arquivos_dias' => null]);
        $this->assertSame(0, $s->limpar(), 'sem prazo não apaga');
        Configuracao::atual()->update(['arquivos_dias' => 90]);
        $caminho = $vai->arquivo_caminho;
        $this->artisan('aspra:limpar-arquivos-whatsapp')->assertSuccessful();

        Storage::disk('documentos')->assertMissing($caminho);
        Storage::disk('documentos')->assertExists($fica->arquivo_caminho);
        $vai->refresh();
        $this->assertNull($vai->arquivo_caminho);
        $this->assertSame('oi', $vai->texto);
        $this->actingAs($this->maria)->get("/atendimento-whatsapp/conversas/{$this->c->id}")->assertSee('arquivo removido');
        $this->actingAs($this->maria)->get($this->url("arquivos/{$vai->id}"))->assertNotFound();
        $this->assertSame(['arquivos' => 1, 'bytes' => $fica->arquivo_bytes, 'guardados' => 1], $s->uso());
    }

    public function test_prazo_e_configurado_pela_presidencia(): void
    {
        $p = User::factory()->create();
        $p->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $p->assignRole('presidente');
        $this->actingAs($p)->get('/atendimento-whatsapp/configurar')->assertOk()->assertSee('Salvar prazo');
        $this->actingAs($p)->put('/atendimento-whatsapp/configurar/arquivos', ['arquivos_dias' => 3])->assertSessionHasErrors();
        $this->actingAs($p)->put('/atendimento-whatsapp/configurar/arquivos', ['arquivos_dias' => 30])->assertSessionHas('success');
        $this->assertSame(30, Configuracao::atual()->arquivos_dias);
        $this->actingAs($p)->put('/atendimento-whatsapp/configurar/arquivos', ['arquivos_dias' => ''])->assertSessionHas('success');
        $this->assertNull(Configuracao::atual()->arquivos_dias);
        $this->actingAs($this->maria)->put('/atendimento-whatsapp/configurar/arquivos', ['arquivos_dias' => 30])->assertRedirect();
        $this->assertNull(Configuracao::atual()->arquivos_dias);
    }
}
