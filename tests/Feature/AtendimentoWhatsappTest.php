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
        // Associado que já disse como prefere ser chamado: vai direto ao menu
        $a = Associado::forceCreate(['nome' => 'JOSÉ DA SILVA', 'cpf' => '11122233344', 'chamar_de' => 'José']);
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
        $this->entrada(['texto' => 'Maria das Dores', 'id' => 'a1n']);
        $this->entrada(['texto' => '0', 'id' => 'a1c']);
        $this->entrada(['texto' => 'Dona Maria', 'id' => 'a1d']);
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

    public function test_numero_desconhecido_robo_pede_nome_cpf_e_como_prefere_ser_chamado(): void
    {
        Queue::fake();
        $a = Associado::forceCreate(['nome' => 'JOÃO PEREIRA', 'cpf' => '52998224725']); // celular não cadastrado
        $this->entrada(['texto' => 'Boa tarde', 'id' => 'i1']);
        $c = Conversa::firstOrFail();
        $ultima = fn () => $c->mensagens()->where('direcao', 'saida')->reorder('id', 'desc')->value('texto');
        $this->assertSame('nome', $c->fresh()->etapa);
        $this->assertStringContainsString('sistema, não com uma pessoa', $ultima());
        $this->assertStringContainsString('nome completo', $ultima());

        $this->entrada(['texto' => 'João', 'id' => 'i2']); // só o primeiro nome: pede de novo
        $this->assertSame('nome', $c->fresh()->etapa);
        $this->entrada(['texto' => 'joão pereira', 'id' => 'i3']);
        $this->assertSame('João Pereira', $c->fresh()->nome_contato);
        $this->assertStringContainsString('CPF', $ultima());

        $this->entrada(['texto' => '123.456.789-00', 'id' => 'i4']); // CPF errado
        $this->assertStringContainsString('não confere', $ultima());
        $this->entrada(['texto' => '529.982.247-25', 'id' => 'i5']);
        $c->refresh();
        $this->assertSame($a->id, $c->associado_id);
        $this->assertStringContainsString('Encontrei o seu cadastro', $ultima());
        $this->assertStringContainsString('chamado(a)', $ultima());

        $this->entrada(['texto' => 'Sargento Pereira', 'id' => 'i6']);
        $c->refresh();
        $this->assertNull($c->etapa);
        $this->assertSame('Sargento Pereira', $c->chamar_de);
        $this->assertSame('Sargento Pereira', $a->fresh()->chamar_de, 'fica na ficha para a próxima vez');
        $this->assertStringContainsString('Obrigado, Sargento Pereira!', $ultima());
        $this->assertStringContainsString('*2* – Financeiro', $ultima());

        $this->entrada(['texto' => '2', 'id' => 'i7']);
        $this->assertSame('fila', $c->fresh()->status);
    }

    private function ultimaSaida(Conversa $c): string
    {
        return (string) $c->mensagens()->where('direcao', 'saida')->reorder('id', 'desc')->value('texto');
    }

    public function test_robo_nao_volta_a_pedir_o_nome_depois_que_a_equipe_mexe(): void
    {
        Queue::fake();
        $s = app(\App\Services\Whatsapp\AtendimentoService::class);
        $gestor = User::factory()->create();
        $gestor->assignRole('presidente');
        $outro = User::factory()->create();
        $outro->assignRole('presidente');
        $ana = Associado::forceCreate(['nome' => 'ANA LIMA', 'cpf' => '52998224725']);
        $juridico = Fila::where('nome', 'Jurídico')->first();
        $um = Canal::create(['nome' => 'Plantão', 'instancia' => 'Um', 'ativo' => true, 'dias' => '1,2,3,4,5,6,7']);
        $um->filas()->attach($juridico->id, ['opcao' => 1]);

        $casos = [
            'assumido e transferido' => ['AspraAdm', fn ($c) => $s->assumir($gestor, $c)],
            'transferido direto do robô' => ['AspraAdm', fn ($c) => null],
            'passado para outra pessoa' => ['AspraAdm', fn ($c) => $s->transferirParaAtendente($gestor, $c, $outro)],
            'vinculado pelo CPF' => ['AspraAdm', fn ($c) => $s->vincularAssociado($gestor, $c, $ana)],
            'número de um setor só' => ['Um', fn ($c) => $s->assumir($gestor, $c)],
        ];
        $i = 0;
        foreach ($casos as $nome => [$instancia, $acao]) {
            $tel = '55849' . (81000000 + ++$i);
            $this->entrada(['instancia' => $instancia, 'numero' => $tel, 'texto' => 'Oi', 'id' => "n{$i}a"]);
            $c = Conversa::where('telefone', $tel)->firstOrFail();
            $this->assertSame('nome', $c->etapa, $nome);
            $acao($c);
            $s->transferirParaSetor($gestor, $c->fresh(), $juridico);
            $antes = $c->mensagens()->where('direcao', 'saida')->count();
            $this->entrada(['instancia' => $instancia, 'numero' => $tel, 'texto' => 'obrigado', 'id' => "n{$i}b"])->assertJson(['status' => 'ok']);
            $this->assertSame($antes, $c->mensagens()->where('direcao', 'saida')->count(), "{$nome}: o robô falou de novo");
            $this->assertSame('fila', $c->fresh()->status, $nome);
        }
    }

    public function test_novo_atendimento_aproveita_a_identificacao_do_anterior(): void
    {
        Queue::fake();
        $n = 0;
        $diz = function (string $tel, string ...$textos) use (&$n) {
            foreach ($textos as $t) {
                $this->entrada(['numero' => $tel, 'texto' => $t, 'id' => 'r' . ++$n]);
            }

            return Conversa::where('telefone', $tel)->latest('id')->firstOrFail();
        };
        $encerrar = fn (Conversa $c) => $c->update(['status' => 'encerrada', 'encerrada_em' => now()]);

        // Não associado: direto ao menu, chamado como pediu
        $c1 = $diz('5584981110001', 'Oi', 'Carlos Souza', '529.982.247-25', 'Carlos', '2');
        $encerrar($c1);
        $c2 = $diz('5584981110001', 'Oi');
        $this->assertNotSame($c1->id, $c2->id);
        $this->assertSame([null, 'Carlos Souza', 'Carlos', '52998224725'], [$c2->etapa, $c2->nome_contato, $c2->chamar_de, $c2->cpf_contato]);
        $this->assertStringContainsString('Olá, Carlos!', $this->ultimaSaida($c2));
        $this->assertStringContainsString('*2* – Financeiro', $this->ultimaSaida($c2));
        $this->assertStringContainsString($c1->numero, $c2->mensagens()->where('direcao', 'sistema')->value('texto'));

        // Vinculado pela equipe, com o celular fora da ficha
        $ana = Associado::forceCreate(['nome' => 'ANA LIMA', 'cpf' => '11144477735', 'chamar_de' => 'Ana']);
        $c3 = $diz('5584981110002', 'Oi');
        $c3->update(['associado_id' => $ana->id]);
        $encerrar($c3);
        $c4 = $diz('5584981110002', 'Oi');
        $this->assertSame([$ana->id, null], [$c4->associado_id, $c4->etapa]);
        $this->assertStringContainsString('Olá, Ana!', $this->ultimaSaida($c4));

        // Não terminou de se identificar, ou faz mais de 12 meses: pergunta
        $encerrar($diz('5584981110003', 'Oi'));
        $this->assertSame('nome', $diz('5584981110003', 'Oi')->etapa);
        $encerrar($c2);
        Conversa::where('telefone', '5584981110001')->update(['ultima_mensagem_em' => now()->subMonths(13)]);
        $this->assertSame('nome', $diz('5584981110001', 'Oi')->etapa);
        // Outro número não herda nada
        $this->assertSame('nome', $diz('5584981110009', 'Oi')->etapa);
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
        // Urgência: já está na fila, e o robô pede a identificação enquanto a equipe não responde
        $this->assertSame('nome', $c->etapa);
        $this->withHeaders(['x-api-key' => 'segredo'])->postJson('/api/whatsapp/entrada', ['instancia' => 'AspraPlantao', 'numero' => '84988887777', 'texto' => 'Carlos Alberto Souza', 'id' => 'p2']);
        $this->assertSame('Carlos Alberto Souza', $c->fresh()->nome_contato);
        $this->assertSame('fila', $c->fresh()->status);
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
