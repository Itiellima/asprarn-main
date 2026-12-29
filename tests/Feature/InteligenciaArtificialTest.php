<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\IaConectorToken;
use App\Models\IaConfiguracao;
use App\Models\IaUso;
use App\Models\ProtocoloDocumento;
use App\Models\ProtocoloProcesso;
use App\Models\ProtocoloTipo;
use App\Models\ProtocoloUnidade;
use App\Models\Reuniao\Reuniao;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Assistente de IA e conector MCP (25/12/2026) */
class InteligenciaArtificialTest extends TestCase
{
    use RefreshDatabase;

    private User $atendente;
    private User $presidente;
    private ProtocoloUnidade $protocolo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Queue::fake();
        config(['services.ia.anthropic_key' => 'chave-de-teste']);
        $this->protocolo = ProtocoloUnidade::where('sigla', 'PROTOCOLO')->firstOrFail();
        $this->atendente = $this->membro('Atendente', 'moderador', $this->protocolo);
        $this->presidente = $this->membro('Presidente', 'presidente', ProtocoloUnidade::where('sigla', 'PRES')->firstOrFail());
        IaConfiguracao::atual()->update(['ativo' => true, 'conector_ativo' => true]);
    }

    private function membro(string $nome, string $perfil, ProtocoloUnidade $u): User
    {
        $user = User::factory()->create(['name' => $nome]);
        $user->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $user->assignRole($perfil);
        $u->usuarios()->attach($user->id);

        return $user;
    }

    private function abrir(string $nivel = 'restrito'): ProtocoloProcesso
    {
        $tipo = ProtocoloTipo::where('nome', 'Comunicação interna')->firstOrFail();
        $this->actingAs($this->atendente)->post('/protocolo', ['tipo_id' => $tipo->id, 'assunto' => 'Pedido de audiência com o Comando', 'nivel_acesso' => $nivel])->assertRedirect();

        return ProtocoloProcesso::latest('id')->firstOrFail();
    }

    private function fakeClaude(string $texto = "Primeiro parágrafo.\n\nSegundo parágrafo."): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => $texto]], 'usage' => ['input_tokens' => 120, 'output_tokens' => 40]])]);
    }

    public function test_assistente_resume_processo_mascara_dados_e_registra_uso(): void
    {
        $this->fakeClaude();
        $p = $this->abrir();
        $p->update(['assunto' => 'Pedido do CPF 123.456.789-09, fone (84) 99999-1234, email fulano@x.com']);

        $r = $this->actingAs($this->atendente)->postJson(route('ia.gerar'), ['funcao' => 'resumir_processo', 'contexto_tipo' => 'protocolo_processo', 'contexto_id' => $p->id]);
        $r->assertOk()->assertJsonPath('texto', "Primeiro parágrafo.\n\nSegundo parágrafo.");
        $this->assertSame('<p>Primeiro parágrafo.</p><p>Segundo parágrafo.</p>', $r->json('html'));

        Http::assertSent(function ($req) use ($p) {
            $corpo = $req['messages'][0]['content'];

            return $req->hasHeader('x-api-key', 'chave-de-teste') && str_contains($corpo, $p->numero)
                && str_contains($corpo, '[CPF]') && !str_contains($corpo, '123.456.789-09')
                && !str_contains($corpo, 'fulano@x.com') && !str_contains($corpo, '99999-1234');
        });
        $this->assertDatabaseHas('ia_usos', ['user_id' => $this->atendente->id, 'funcao' => 'resumir_processo', 'tokens_entrada' => 120]);
    }

    public function test_sigiloso_desligado_perfil_e_limite_bloqueiam(): void
    {
        $this->fakeClaude();
        $sig = $this->abrir('sigiloso');
        $this->actingAs($this->atendente)->postJson(route('ia.gerar'), ['funcao' => 'resumir_processo', 'contexto_tipo' => 'protocolo_processo', 'contexto_id' => $sig->id])
            ->assertStatus(422)->assertJsonFragment(['erro' => 'Processo sigiloso não é enviado à IA.']);

        IaConfiguracao::atual()->update(['limite_mensal' => 1]);
        $this->actingAs($this->atendente)->postJson(route('ia.gerar'), ['funcao' => 'assistente', 'instrucao' => 'Escreva um e-mail'])->assertOk();
        $this->actingAs($this->atendente)->postJson(route('ia.gerar'), ['funcao' => 'assistente', 'instrucao' => 'De novo'])->assertStatus(422);

        IaConfiguracao::atual()->update(['ativo' => false]);
        $this->actingAs($this->presidente)->postJson(route('ia.gerar'), ['funcao' => 'assistente', 'instrucao' => 'x'])->assertStatus(422);

        // Associado nunca entra
        $assoc = User::factory()->create();
        $assoc->assignRole('associado');
        $this->actingAs($assoc)->postJson(route('ia.gerar'), ['funcao' => 'assistente', 'instrucao' => 'x'])->assertStatus(403);
        Http::assertSentCount(1);
    }

    public function test_botoes_aparecem_nas_telas_e_configuracao_salva(): void
    {
        $p = $this->abrir();
        $this->actingAs($this->atendente)->get(route('protocolo.show', $p))->assertOk()->assertSee('Resumir com IA');
        $this->actingAs($this->atendente)->get(route('protocolo.documentos.create', [$p, 'especie' => 'despacho']))->assertOk()->assertSee('Redigir com IA')->assertSee('Revisar o texto com IA');
        $this->actingAs($this->atendente)->get(route('ia.assistente'))->assertOk()->assertSee('Assistente de IA');

        // A senha é pedida ao abrir a tela, para não perder o que foi marcado ao salvar
        $this->actingAs($this->presidente)->get(route('ia.config'))->assertRedirect(route('password.confirm'));
        $this->actingAs($this->presidente)->withSession(['auth.password_confirmed_at' => time()])->get(route('ia.config'))->assertOk()->assertSee('configurada');
        $this->actingAs($this->presidente)->withSession(['auth.password_confirmed_at' => time()])->post(route('ia.config.salvar'), [
            'ativo' => 1, 'conector_ativo' => 0, 'provedor' => 'openai', 'modelo' => 'gpt-x', 'perfis' => ['presidente', 'associado'],
            'funcoes' => ['assistente'], 'limite_mensal' => 50, 'mascarar_dados' => 1, 'conector_validade_dias' => 30, 'nivel_dados' => 2, 'perfis_liberam_dados' => ['presidente', 'estagiario'],
        ])->assertRedirect();
        $c = IaConfiguracao::atual();
        $this->assertSame('openai', $c->provedor);
        $this->assertSame(['presidente'], $c->perfis); // associado é retirado
        $this->assertFalse($c->conector_ativo);
        $this->assertSame(2, $c->nivel());
        $this->assertSame(['presidente'], $c->perfis_liberam_dados); // estagiário não libera dados

        // Moderador não configura
        $this->actingAs($this->atendente)->get(route('ia.config'))->assertRedirect();
    }

    private function mcp(string $chave, array $corpo)
    {
        return $this->postJson('/api/mcp/' . $chave, $corpo);
    }

    public function test_conector_mcp_lista_ferramentas_consulta_e_rascunha(): void
    {
        $p = $this->abrir();
        Associado::forceCreate(['nome' => 'Joaquim Teste da Silva', 'cpf' => '52998224725']);

        // Gera a chave pela tela (aparece uma vez)
        $this->actingAs($this->atendente)->withSession(['auth.password_confirmed_at' => time()])->post(route('ia.conector.gerar'), ['nome' => 'Claude'])
            ->assertRedirect(route('ia.conector'))->assertSessionHas('nova_chave');
        $chave = session('nova_chave');
        $this->assertStringStartsWith('aspra_', $chave);
        $this->assertDatabaseMissing('ia_conector_tokens', ['token_hash' => $chave]);
        auth()->logout();

        $this->mcp($chave, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18']])
            ->assertOk()->assertJsonPath('result.protocolVersion', '2025-06-18')->assertJsonPath('result.serverInfo.name', 'aspra-pmrn');
        $this->mcp($chave, ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->assertStatus(202);
        $nomes = collect($this->mcp($chave, ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'])->json('result.tools'))->pluck('name');
        $this->assertTrue($nomes->contains('rascunhar_documento') && $nomes->contains('buscar_associados'));

        $r = $this->mcp($chave, ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'buscar_associados', 'arguments' => ['texto' => 'Joaquim']]]);
        $r->assertJsonPath('result.isError', false);
        $texto = $r->json('result.content.0.text');
        $this->assertStringContainsString('Joaquim Teste da Silva', $texto);
        $this->assertStringNotContainsString('52998224725', $texto); // CPF mascarado

        $r = $this->mcp($chave, ['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/call', 'params' => ['name' => 'ver_processo', 'arguments' => ['numero' => $p->numero]]]);
        $this->assertStringContainsString('Pedido de audiência', $r->json('result.content.0.text'));

        $r = $this->mcp($chave, ['jsonrpc' => '2.0', 'id' => 5, 'method' => 'tools/call', 'params' => ['name' => 'rascunhar_documento', 'arguments' => [
            'numero' => $p->numero, 'tipo' => 'despacho', 'titulo' => 'Despacho inicial', 'texto' => "Encaminhe-se.\n\nCumpra-se."]]]);
        $r->assertJsonPath('result.isError', false);
        $doc = ProtocoloDocumento::latest('id')->firstOrFail();
        $this->assertSame('rascunho', $doc->status);
        $this->assertSame($this->atendente->id, (int) $doc->autor_id);
        $this->assertStringContainsString('<p>Encaminhe-se.</p>', $doc->conteudo);

        $this->assertGreaterThanOrEqual(3, IaUso::where('provedor', 'conector')->count());
    }

    public function test_conector_recusa_chave_errada_revogada_sigiloso_e_desligado(): void
    {
        [$t, $chave] = IaConectorToken::gerar($this->atendente, 'Claude', 90);
        $this->mcp('aspra_errada', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertStatus(401);
        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Authorization' => "Bearer {$chave}"])->assertOk();

        $sig = $this->abrir('sigiloso');
        $r = $this->mcp($chave, ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'ver_processo', 'arguments' => ['numero' => $sig->numero]]]);
        $r->assertJsonPath('result.isError', true);

        // Perfil sem a lista de associados (financeiro) não busca associados
        $fin = $this->membro('Tesoureiro', 'financeiro', $this->protocolo);
        [, $chaveFin] = IaConectorToken::gerar($fin, 'Claude', 90);
        $this->mcp($chaveFin, ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'buscar_associados', 'arguments' => ['texto' => 'Joa']]])
            ->assertJsonPath('result.isError', true);

        $t->update(['revogado_em' => now()]);
        $this->mcp($chave, ['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/list'])->assertStatus(401);

        IaConfiguracao::atual()->update(['conector_ativo' => false]);
        $this->mcp($chaveFin, ['jsonrpc' => '2.0', 'id' => 5, 'method' => 'tools/list'])->assertStatus(403);
    }

    public function test_todas_as_ferramentas_respondem_sem_erro_interno(): void
    {
        $p = $this->abrir();
        $a = Associado::forceCreate(['nome' => 'Maria Teste', 'cpf' => '11144477735']);
        [, $chave] = IaConectorToken::gerar($this->presidente, 'Claude', 90);
        $chamadas = [
            ['quem_sou_eu', []], ['resumo_da_associacao', []], ['buscar_associados', ['texto' => 'Maria']], ['ver_associado', ['id' => $a->id]],
            ['minhas_pendencias', []], ['buscar_processos', ['texto' => 'audiência']], ['ver_processo', ['numero' => $p->numero]],
            ['buscar_documentos', ['texto' => 'ofício']], ['preparar_reuniao', ['titulo' => 'Reunião de teste']],
            ['tipos_de_documento', []], ['buscar_casos_juridicos', ['texto' => 'xyz']], ['ver_caso_juridico', ['numero' => 'nao-existe']],
        ];
        foreach ($chamadas as $i => [$nome, $args]) {
            $r = $this->mcp($chave, ['jsonrpc' => '2.0', 'id' => $i, 'method' => 'tools/call', 'params' => ['name' => $nome, 'arguments' => $args]]);
            $r->assertOk();
            $this->assertStringNotContainsString('Erro interno', (string) $r->json('result.content.0.text'), $nome . ': ' . $r->json('result.content.0.text'));
        }
    }

    private function ferramenta(User $u, string $nome, array $args): array
    {
        [, $chave] = IaConectorToken::gerar($u, 'Claude', 90);
        $r = $this->mcp($chave, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $nome, 'arguments' => $args]])->assertOk();

        return [$r->json('result.isError'), $r->json('result.content.0.text')];
    }

    public function test_conector_busca_documentos_so_do_que_a_pessoa_ve(): void
    {
        $p = $this->abrir();
        $sig = $this->abrir('sigiloso');
        $cria = fn ($proc, $titulo, $extra = []) => ProtocoloDocumento::forceCreate($extra + ['processo_id' => $proc->id, 'ordem' => 50 + ProtocoloDocumento::count(),
            'especie' => 'oficio', 'titulo' => $titulo, 'conteudo' => 'x', 'status' => 'assinado']);
        $doc = $cria($p, 'Pedido ao Comando Geral');
        $cria($sig, 'Segredo ao Comando Geral');
        $cria($p, 'Anulado ao Comando Geral', ['status' => 'cancelado', 'cancelado_em' => now()]);

        // Acha pelo tipo + título, sem ligar para hífen, acento do tipo e palavras como "quero o"
        foreach (['quero o ofício do Comando-Geral', 'oficio comando', $doc->numeroDocumento()] as $busca) {
            [$erro, $texto] = $this->ferramenta($this->atendente, 'buscar_documentos', ['texto' => $busca]);
            $this->assertFalse($erro, $texto);
            $this->assertCount(1, json_decode($texto, true), $busca);
            $this->assertStringContainsString('Pedido ao Comando Geral', $texto);
        }
        // Sigiloso não sai nem para a Presidência
        $this->assertStringNotContainsString('Segredo', $this->ferramenta($this->presidente, 'buscar_documentos', ['texto' => 'Comando'])[1]);
        // Quem é de outro setor não acha
        $fora = $this->membro('Tesoureiro', 'financeiro', ProtocoloUnidade::whereNotIn('id', $p->tramitou()->pluck('protocolo_unidades.id'))->firstOrFail());
        $this->assertSame([], json_decode($this->ferramenta($fora, 'buscar_documentos', ['texto' => 'Comando'])[1], true));
        $this->assertTrue($this->ferramenta($this->atendente, 'buscar_documentos', ['texto' => 'o de'])[0]);
    }

    public function test_conector_prepara_reuniao_sem_marcar_e_a_tela_abre_preenchida(): void
    {
        $quando = now()->addDays(3)->setTime(15, 30);
        [$erro, $texto] = $this->ferramenta($this->presidente, 'preparar_reuniao', ['titulo' => 'Promoções de 2027', 'tipo' => 'diretoria',
            'inicio' => $quando->format('Y-m-d H:i'), 'pauta' => 'Quadro de vagas']);
        $this->assertFalse($erro, $texto);
        $this->assertSame(0, Reuniao::count()); // só prepara
        $link = json_decode($texto, true)['link'];

        $this->actingAs($this->presidente)->get($link)->assertOk()->assertSee('Reunião preparada pelo Claude')->assertSee('value="Promoções de 2027"', false)
            ->assertSee($quando->format('Y-m-d\TH:i'))->assertSee('Quadro de vagas');

        // O link é só de quem pediu
        $outro = $this->membro('Outro presidente', 'presidente_deliberativo', $this->protocolo);
        $this->actingAs($outro)->get($link)->assertOk()->assertDontSee('Promoções de 2027')->assertSee('venceu ou foi pedida por outra pessoa');

        // Recusas: data passada, data inválida, Jurídico sem caso, setor inexistente e perfil que não marca
        foreach ([['inicio' => '2020-01-01 09:00'], ['inicio' => 'amanhã'], ['tipo' => 'juridico'], ['tipo' => 'setor', 'setor' => 'zzz'], ['tipo' => 'saude']] as $args) {
            $this->assertTrue($this->ferramenta($this->presidente, 'preparar_reuniao', $args + ['titulo' => 'X'])[0], json_encode($args));
        }
        $this->assertTrue($this->ferramenta($this->atendente, 'preparar_reuniao', ['titulo' => 'X'])[0]);
        [$erro, $texto] = $this->ferramenta($this->presidente, 'preparar_reuniao', ['titulo' => 'X', 'tipo' => 'setor', 'setor' => 'protocolo']);
        $this->assertFalse($erro, $texto);
    }

    public function test_menu_mostra_o_conector_mesmo_com_o_assistente_ligado(): void
    {
        $this->actingAs($this->atendente)->get(route('ia.assistente'))->assertOk()
            ->assertSee('bi-plug me-1"></i> Conectar ao Claude', false);
        $this->actingAs($this->atendente)->get(route('ia.conector'))->assertRedirect(route('password.confirm'));
    }
}
