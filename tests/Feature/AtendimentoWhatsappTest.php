<?php

namespace Tests\Feature;

use App\Jobs\EnviarMensagemWhatsapp;
use App\Models\Associado;
use App\Models\User;
use App\Models\Whatsapp\Canal;
use App\Models\Whatsapp\Conversa;
use App\Models\Whatsapp\Fila;
use App\Models\Whatsapp\Mensagem;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AtendimentoWhatsappTest extends TestCase
{
    use RefreshDatabase;

    private User $financeiro;
    private User $advogado;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        config(['services.n8n.token' => 'segredo', 'services.n8n.webhook_whatsapp' => 'https://n8n.teste/webhook/wpp']);
        $this->financeiro = User::factory()->create(['name' => 'Maria Tesouraria']);
        $this->financeiro->assignRole('financeiro');
        $this->advogado = User::factory()->create(['name' => 'Dr. Exemplo']);
        $this->advogado->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save(); // advogado exige 2 etapas
        $this->advogado->assignRole('advogado');
        Fila::where('nome', 'Financeiro')->first()->atendentes()->attach($this->financeiro->id);
        Fila::where('nome', 'Jurídico')->first()->atendentes()->attach($this->advogado->id);
        // ADM sem horário (24h) para o teste não depender da hora
        Canal::where('instancia', 'AspraAdm')->update(['hora_inicio' => null, 'hora_fim' => null, 'dias' => '1,2,3,4,5,6,7']);
    }

    private function entrada(array $dados): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(['x-api-key' => 'segredo'])->postJson('/api/whatsapp/entrada', $dados + ['instancia' => 'AspraAdm', 'numero' => '5584999990000']);
    }

    public function test_robo_se_apresenta_como_sistema_mostra_menu_e_poe_na_fila(): void
    {
        Queue::fake();
        $a = Associado::forceCreate(['nome' => 'JOSÉ DA SILVA', 'cpf' => '11122233344']);
        $a->contato()->create(['tel_celular' => '(84) 9 9999-0000']);

        $this->entrada(['texto' => 'Bom dia', 'id' => 'msg1'])->assertOk()->assertJson(['status' => 'ok']);
        $c = Conversa::firstOrFail();
        $this->assertSame('robo', $c->status);
        $this->assertSame($a->id, $c->associado_id, 'achou o associado pelo celular');

        $boasVindas = $c->mensagens()->where('direcao', 'saida')->first();
        $this->assertStringContainsString('Olá, José!', $boasVindas->texto);
        $this->assertStringContainsString('sistema, não com uma pessoa', $boasVindas->texto);
        $this->assertStringContainsString('*2* – Financeiro', $boasVindas->texto);
        Queue::assertPushed(EnviarMensagemWhatsapp::class, fn ($j) => str_starts_with($j->texto, '*Atendimento automático ASPRA*'));

        // Mensagem repetida pelo n8n: ignora
        $this->entrada(['texto' => 'Bom dia', 'id' => 'msg1'])->assertJson(['status' => 'ignorada']);

        // Opção inválida: repete o menu; opção 2: fila do Financeiro
        $this->entrada(['texto' => 'quero falar', 'id' => 'msg2']);
        $this->assertSame('robo', $c->fresh()->status);
        $this->entrada(['texto' => '2', 'id' => 'msg3']);
        $c->refresh();
        $this->assertSame('fila', $c->status);
        $this->assertSame('Financeiro', $c->fila->nome);
        $this->assertStringContainsString($c->numero, $c->mensagens()->where('direcao', 'saida')->reorder('id', 'desc')->value('texto'));

        // Sem token: recusado
        $this->flushHeaders()->postJson('/api/whatsapp/entrada', ['instancia' => 'AspraAdm', 'numero' => '5584999990000', 'texto' => 'x'])->assertStatus(401);
    }

    public function test_atendente_assume_responde_com_o_nome_transfere_e_encerra(): void
    {
        Queue::fake();
        $this->entrada(['texto' => 'Oi', 'id' => 'a1']);
        $this->entrada(['texto' => '2', 'id' => 'a2']);
        $c = Conversa::firstOrFail();

        // O advogado não atende no Financeiro
        $this->actingAs($this->advogado)->get("/atendimento-whatsapp/conversas/{$c->id}")->assertForbidden();
        $this->actingAs($this->financeiro)->get('/atendimento-whatsapp')->assertOk()->assertSee($c->numero);

        $this->actingAs($this->financeiro)->post("/atendimento-whatsapp/conversas/{$c->id}/assumir")->assertSessionHas('success');
        $this->assertSame('atendimento', $c->fresh()->status);

        $this->actingAs($this->financeiro)->post("/atendimento-whatsapp/conversas/{$c->id}/responder", ['texto' => 'Sua mensalidade de novembro está paga.'])->assertRedirect();
        Queue::assertPushed(EnviarMensagemWhatsapp::class, fn ($j) => $j->texto === "*Maria Tesouraria – Financeiro*\nSua mensalidade de novembro está paga.");

        // Nota interna não vai para o WhatsApp
        $antes = Queue::pushed(EnviarMensagemWhatsapp::class)->count();
        $this->actingAs($this->financeiro)->post("/atendimento-whatsapp/conversas/{$c->id}/nota", ['texto' => 'Conferido no extrato'])->assertSessionHas('success');
        $this->assertSame($antes, Queue::pushed(EnviarMensagemWhatsapp::class)->count());

        // Transfere para o Jurídico: volta para a fila, e o advogado passa a ver
        $juridico = Fila::where('nome', 'Jurídico')->first();
        $this->actingAs($this->financeiro)->post("/atendimento-whatsapp/conversas/{$c->id}/transferir", ['destino' => "setor:{$juridico->id}", 'motivo' => 'Dúvida sobre ação'])
            ->assertRedirect('/atendimento-whatsapp');
        $c->refresh();
        $this->assertSame('fila', $c->status);
        $this->assertNull($c->atendente_id);
        $this->actingAs($this->advogado)->get("/atendimento-whatsapp/conversas/{$c->id}")->assertOk()->assertSee('Dúvida sobre ação');

        // Responder já assume
        $this->actingAs($this->advogado)->post("/atendimento-whatsapp/conversas/{$c->id}/responder", ['texto' => 'Vou verificar o processo.']);
        $this->assertSame($this->advogado->id, $c->fresh()->atendente_id);
        Queue::assertPushed(EnviarMensagemWhatsapp::class, fn ($j) => str_starts_with($j->texto, '*Dr. Exemplo – Jurídico*'));

        $this->actingAs($this->advogado)->post("/atendimento-whatsapp/conversas/{$c->id}/encerrar")->assertRedirect('/atendimento-whatsapp');
        $this->assertSame('encerrada', $c->fresh()->status);

        // Nova mensagem depois de encerrado: novo atendimento, de volta ao robô
        $this->entrada(['texto' => 'Oi de novo', 'id' => 'a3']);
        $this->assertSame(2, Conversa::count());
        $this->assertSame('robo', Conversa::latest('id')->first()->status);
    }

    public function test_numero_com_um_setor_vai_direto_para_a_fila(): void
    {
        Queue::fake();
        $plantao = Fila::where('nome', 'Plantão jurídico')->first();
        $canal = Canal::create(['nome' => 'Plantão Jurídico', 'instancia' => 'AspraPlantao', 'ativo' => true, 'dias' => '1,2,3,4,5,6,7']);
        $canal->filas()->attach($plantao->id, ['opcao' => 1]);

        $this->withHeaders(['x-api-key' => 'segredo'])->postJson('/api/whatsapp/entrada', ['instancia' => 'AspraPlantao', 'numero' => '84988887777@s.whatsapp.net', 'texto' => 'Fui preso', 'id' => 'p1'])
            ->assertJson(['status' => 'ok']);
        $c = Conversa::firstOrFail();
        $this->assertSame('fila', $c->status);
        $this->assertSame($plantao->id, $c->fila_id);
        $this->assertSame('5584988887777', $c->telefone);
    }

    public function test_envio_pelo_n8n_usa_a_instancia_do_numero(): void
    {
        Http::fake(['n8n.teste/*' => Http::response(['id' => 'wamid.1'], 200)]);
        $this->entrada(['texto' => 'Oi', 'id' => 'e1']);
        $m = Mensagem::where('direcao', 'saida')->firstOrFail();
        $this->assertSame('enviada', $m->envio);
        Http::assertSent(fn ($r) => $r['instancia'] === 'AspraAdm' && $r['numero'] === '5584999990000' && $r->hasHeader('x-api-key', 'segredo'));
    }

    public function test_configurar_numeros_e_setores(): void
    {
        $pres = User::factory()->create();
        $pres->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $pres->assignRole('presidente');
        $fin = Fila::where('nome', 'Financeiro')->first();

        $this->actingAs($pres)->get('/atendimento-whatsapp/configurar')->assertOk()->assertSee('AspraAdm');
        $this->actingAs($pres)->post('/atendimento-whatsapp/configurar/numeros', [
            'nome' => 'Financeiro', 'instancia' => 'AspraFin', 'numero' => '(84) 9 0000-0000', 'ativo' => 1, 'padrao' => 1,
            'hora_inicio' => '08:00', 'hora_fim' => '16:00', 'dias' => [1, 2, 3, 4, 5], 'filas' => [$fin->id => 1],
        ])->assertSessionHas('success');
        $canal = Canal::where('instancia', 'AspraFin')->firstOrFail();
        $this->assertTrue($canal->padrao);
        $this->assertFalse(Canal::where('instancia', 'AspraAdm')->first()->padrao, 'só um número dos avisos automáticos');
        $this->assertSame([$fin->id], $canal->filas->pluck('id')->all());

        // Financeiro (perfil) não configura
        $this->actingAs($this->financeiro)->get('/atendimento-whatsapp/configurar')->assertRedirect();
    }
}
