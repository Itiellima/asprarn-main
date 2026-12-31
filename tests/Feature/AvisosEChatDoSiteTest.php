<?php

namespace Tests\Feature;

use App\Jobs\EnviarAvisoAssociado;
use App\Jobs\EnviarMensagemWhatsapp;
use App\Models\Associado;
use App\Models\Notificacao;
use App\Models\User;
use App\Models\Whatsapp\Canal;
use App\Models\Whatsapp\Conversa;
use App\Models\Whatsapp\Fila;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Avisos por WhatsApp/e-mail/sistema conforme o associado marcou, e chat do site com a equipe (25/12/2026) */
class AvisosEChatDoSiteTest extends TestCase
{
    use RefreshDatabase;

    private Associado $a;
    private User $ua;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->a = Associado::forceCreate(['nome' => 'CABO BELTRANO', 'cpf' => '52998224725']);
        $this->a->contato()->create(['tel_celular' => '(84) 9 8888-7777', 'email' => 'cabo@exemplo.com']);
        $this->ua = User::factory()->create(['associado_id' => $this->a->id, 'name' => 'CABO BELTRANO']);
        $this->ua->assignRole('associado');
        Canal::where('tipo', 'site')->update(['hora_inicio' => null, 'hora_fim' => null, 'dias' => '1,2,3,4,5,6,7']);
    }

    public function test_associado_escolhe_por_onde_recebe_e_o_aviso_respeita(): void
    {
        config(['services.n8n.webhook_comunicado' => 'https://n8n.teste/comunicado', 'services.n8n.token' => 'x']);
        Http::fake(['*' => Http::response(['ok' => true])]);

        $this->actingAs($this->ua)->get(route('minha-area.avisos'))->assertOk()->assertSee('WhatsApp')->assertSee('cabo@exemplo.com');
        $this->actingAs($this->ua)->put(route('minha-area.avisos.salvar'), ['aviso_email' => '1'])->assertSessionHas('success'); // desliga WhatsApp e divulgações
        $this->a->refresh();
        $this->assertFalse($this->a->aviso_whatsapp);
        $this->assertTrue($this->a->aviso_email);
        $this->assertDatabaseHas('auditorias', ['evento' => 'associado_avisos_alterados']);

        // Aviso comum: aparece no sistema e sai só por e-mail
        Notificacao::create(['associado_id' => $this->a->id, 'titulo' => 'Pagamento recebido', 'mensagem' => 'Obrigado!', 'lida' => false]);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['canal'] === 'email' && $r['email'] === 'cabo@exemplo.com' && str_contains($r['mensagem'], 'Mensagem automática do sistema'));

        // Divulgação: ele não aceita fora do sistema
        Notificacao::create(['associado_id' => $this->a->id, 'titulo' => 'Festa junina', 'mensagem' => 'Venha!', 'tipo' => 'divulgacao', 'lida' => false]);
        Http::assertSentCount(1);
        $this->assertDatabaseHas('notificacoes', ['titulo' => 'Festa junina', 'email_em' => null]);
    }

    public function test_contador_leva_aos_avisos_e_zera_depois_de_vistos(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $deOutro = Associado::forceCreate(['nome' => 'OUTRO', 'cpf' => '86288366757']);
        $outro = Notificacao::create(['associado_id' => $deOutro->id, 'titulo' => 'De outro', 'mensagem' => 'x', 'lida' => false]);
        Notificacao::create(['associado_id' => $this->ua->associado_id, 'titulo' => 'Convite para reunião', 'mensagem' => 'Entre pelo link.', 'link' => 'https://exemplo.test/reuniao', 'lida' => false]);
        Notificacao::create(['associado_id' => $this->ua->associado_id, 'titulo' => 'Link inválido', 'mensagem' => 'x', 'link' => 'javascript:alert(1)', 'lida' => false]);

        $this->actingAs($this->ua)->get(route('dashboard'))->assertOk()->assertSee('Você tem 2 avisos novos')->assertSee(route('minha-area.avisos'), false);
        $this->actingAs($this->ua)->get(route('minha-area.avisos'))->assertOk()->assertSee('Convite para reunião')->assertSee('novo</span>', false)
            ->assertSee('href="https://exemplo.test/reuniao"', false)->assertDontSee('javascript:alert(1)', false)->assertDontSee('De outro');

        $this->actingAs($this->ua)->get(route('dashboard'))->assertOk()->assertDontSee('avisos novos');
        $this->actingAs($this->ua)->get(route('minha-area.avisos'))->assertSee('Convite para reunião')->assertDontSee('novo</span>', false);
        $this->assertFalse((bool) $outro->fresh()->lida, 'só marca os do próprio associado');
    }

    public function test_equipe_marca_preferencias_na_ficha_e_envia_aviso_em_massa(): void
    {
        Queue::fake();
        $outro = Associado::forceCreate(['nome' => 'SOLDADO SEM WPP', 'cpf' => '11144477735', 'aviso_whatsapp' => false, 'aviso_email' => false, 'aviso_app' => false]);
        $sec = User::factory()->create();
        $sec->assignRole('moderador');

        $this->actingAs($sec)->get(route('associado.show', $this->a->id))->assertOk()->assertSee('Avisos ao associado');
        $this->actingAs($sec)->put(route('avisos.preferencias', $this->a), ['aviso_whatsapp' => '1', 'aviso_email' => '1', 'aviso_divulgacoes' => '1'])->assertSessionHas('success');
        $this->assertSame($sec->id, $this->a->fresh()->avisos_alterados_por);

        $this->actingAs($sec)->get(route('avisos.index'))->assertOk()->assertSee('Novo aviso');
        $this->actingAs($sec)->post(route('avisos.enviar'), ['titulo' => 'Assembleia geral', 'mensagem' => 'Dia 10, às 9h, na sede.', 'tipo' => 'expediente', 'alcance' => 'todos'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, '2 associado'));
        $this->assertSame(2, Notificacao::where('titulo', 'Assembleia geral')->count());
        Queue::assertPushed(EnviarAvisoAssociado::class, 1); // o outro só recebe no sistema

        // Quem não é da equipe de avisos não envia
        $fin = User::factory()->create();
        $fin->assignRole('financeiro');
        $this->actingAs($fin)->post(route('avisos.enviar'), ['titulo' => 'x', 'mensagem' => 'y', 'tipo' => 'expediente', 'alcance' => 'todos'])->assertRedirect();
        $this->assertSame(0, Notificacao::where('titulo', 'x')->count());
    }

    public function test_visitante_conversa_pelo_site_robo_se_identifica_e_atendente_aparece_com_nome(): void
    {
        Queue::fake();
        $this->get('/')->assertOk()->assertSee('Fale com a ASPRA');

        $r = $this->postJson(route('chat.iniciar'), ['nome' => 'Maria Visitante', 'chamar_de' => 'Maria', 'cpf' => '111.444.777-35', 'email' => 'maria@ex.com', 'mensagem' => 'Quero me associar', 'aceite' => '1'])->assertOk();
        $token = $r->json('token');
        $this->assertSame(48, strlen($token));
        $this->assertStringContainsString('sistema', $r->json('mensagens.1.texto'));
        $this->assertSame('robo', $r->json('mensagens.1.de'));
        $this->assertNotEmpty($r->json('opcoes'));

        $fila = Fila::where('nome', 'Atendimento geral')->first();
        $opcao = collect($r->json('opcoes'))->firstWhere('nome', 'Atendimento geral')['opcao'];
        $this->postJson(route('chat.enviar', $token), ['texto' => $opcao])->assertOk()->assertJson(['status' => 'fila']);

        $c = Conversa::where('token', $token)->firstOrFail();
        $this->assertSame('site', $c->origem);
        $this->assertSame('11144477735', $c->cpf_contato);
        $this->assertSame('Maria', $c->chamar_de);
        $this->assertStringContainsString('Olá, Maria!', $r->json('mensagens.1.texto'));
        $this->assertNull($c->associado_id); // CPF não é de associado
        $this->assertSame($fila->id, $c->fila_id);

        // A equipe atende pela tela de Atendimento: assume, responde e transfere
        $sec = User::factory()->create(['name' => 'Ana Secretaria']);
        $sec->assignRole('moderador');
        $fila->atendentes()->attach($sec->id);
        $this->actingAs($sec)->get(route('atendimento.show', $c))->assertOk()->assertSee('Chat do site');
        $this->actingAs($sec)->post(route('atendimento.assumir', $c));
        $this->actingAs($sec)->post(route('atendimento.responder', $c), ['texto' => 'Olá Maria, posso ajudar!']);
        Queue::assertNotPushed(EnviarMensagemWhatsapp::class); // site não passa pelo n8n

        auth()->logout();
        $e = $this->getJson(route('chat.mensagens', $token))->assertOk();
        $ultima = collect($e->json('mensagens'))->last();
        $this->assertSame('equipe', $ultima['de']);
        $this->assertSame('Ana Secretaria', $ultima['autor']);
        $this->assertStringContainsString('Ana Secretaria', $e->json('situacao'));

        $fin = Fila::where('nome', 'Financeiro')->first();
        $this->actingAs($sec)->post(route('atendimento.transferir', $c), ['destino' => 'setor:' . $fin->id, 'motivo' => 'mensalidade']);
        auth()->logout();
        $this->getJson(route('chat.mensagens', $token))->assertJson(['status' => 'fila'])->assertSee('Financeiro');
        // Notas internas não aparecem para o visitante
        $this->assertFalse(collect($this->getJson(route('chat.mensagens', $token))->json('mensagens'))->contains(fn ($m) => str_contains($m['texto'], 'mensalidade')));

        $this->getJson('/chat/' . str_repeat('a', 48))->assertNotFound();
    }

    public function test_associado_logado_conversa_sem_preencher_dados_e_equipe_nao_ve_o_chat(): void
    {
        Queue::fake();
        $this->actingAs($this->ua)->postJson(route('chat.iniciar'), ['mensagem' => 'Dúvida sobre convênio'])->assertOk();
        $c = Conversa::where('origem', 'site')->firstOrFail();
        $this->assertSame($this->a->id, $c->associado_id);
        $this->assertSame($this->ua->id, $c->user_id);
        auth()->logout();

        $this->postJson(route('chat.iniciar'), ['mensagem' => 'oi'])->assertStatus(422); // visitante precisa de nome e aceite
        // Visitante sem CPF ou com CPF inválido não começa
        $this->postJson(route('chat.iniciar'), ['nome' => 'Fulano de Tal', 'chamar_de' => 'Fulano', 'mensagem' => 'oi', 'aceite' => '1'])->assertStatus(422)->assertJsonValidationErrors('cpf');
        $this->postJson(route('chat.iniciar'), ['nome' => 'Fulano de Tal', 'chamar_de' => 'Fulano', 'cpf' => '123.456.789-00', 'mensagem' => 'oi', 'aceite' => '1'])->assertStatus(422)->assertJsonValidationErrors('cpf');
        // Associado que não está logado é reconhecido pelo CPF, e o robô o chama pelo nome
        $r = $this->postJson(route('chat.iniciar'), ['nome' => 'Beltrano dos Santos', 'chamar_de' => 'cabo Beltrano', 'cpf' => '529.982.247-25', 'mensagem' => 'oi', 'aceite' => '1'])->assertOk();
        $this->assertSame($this->a->id, Conversa::where('token', $r->json('token'))->value('associado_id'));
        $this->assertStringContainsString('Olá, Cabo', $r->json('mensagens.1.texto'));
        $this->postJson(route('chat.iniciar'), ['nome' => 'Bot Spam', 'chamar_de' => 'Bot', 'cpf' => '111.444.777-35', 'mensagem' => 'spam', 'aceite' => '1', 'website' => 'http://x'])->assertStatus(422);

        $pres = User::factory()->create();
        $pres->assignRole('presidente');
        $pres->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($pres)->get(route('avisos.index'))->assertOk()->assertDontSee('Fale com a ASPRA');
    }

    public function test_botao_da_equipe_so_aparece_para_quem_a_tela_deixa_entrar(): void
    {
        // Conta de associado que está num setor, mas sem o perfil de setor: nem botão, nem "acesso negado"
        $this->ua->assignRole('admin');
        \App\Models\ProtocoloUnidade::where('sigla', 'DRP')->firstOrFail()->usuarios()->attach($this->ua->id);
        \App\Models\ProtocoloUnidade::where('sigla', 'FIN')->firstOrFail()->usuarios()->attach($this->ua->id);
        $this->actingAs($this->ua)->get('/dashboard')->assertOk()->assertDontSee('Avisos aos associados')->assertDontSee(route('loja.index') . '"', false);

        // Com o perfil de setor (dado pelo cargo na Diretoria ou pela tela de setores), botão e tela batem
        $this->ua->assignRole('membro_setor');
        $this->actingAs($this->ua)->get('/dashboard')->assertSee('Avisos aos associados');
        $this->actingAs($this->ua)->get(route('avisos.index'))->assertOk();
        $this->actingAs($this->ua)->get(route('loja.index'))->assertOk();
    }
}
