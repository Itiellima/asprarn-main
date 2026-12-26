<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\Auditoria;
use App\Models\IaConectorToken;
use App\Models\IaConfiguracao;
use App\Models\Juridico\Caso;
use App\Models\Juridico\Documento;
use App\Models\Juridico\Modelo;
use App\Models\Juridico\TipoCaso;
use App\Models\User;
use App\Services\Juridico\CasoService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/** Peças jurídicas com IA, modelos em texto e níveis de segurança dos dados (25/12/2026) */
class PecaComIaTest extends TestCase
{
    use RefreshDatabase;

    private User $adv;
    private Associado $assoc;
    private Caso $caso;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('documentos');
        config(['services.ia.anthropic_key' => 'chave-de-teste']);
        IaConfiguracao::atual()->update(['ativo' => true, 'conector_ativo' => true]);

        $this->adv = User::factory()->create(['name' => 'Dra. Advogada', 'oab' => '18314', 'oab_uf' => 'RN', 'two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
        $this->adv->assignRole('advogado');
        $this->assoc = Associado::forceCreate(['nome' => 'JOSÉ DA SILVA SOUZA', 'cpf' => '52998224725', 'rg' => '1234567', 'graduacao' => '3º Sgt', 'matricula' => '7654321']);
        $this->caso = app(CasoService::class)->abrir($this->adv, ['tipo_id' => TipoCaso::where('categoria', 'individual')->firstOrFail()->id,
            'titulo' => 'Promoção de JOSÉ DA SILVA SOUZA', 'associados' => [$this->assoc->id], 'responsaveis' => [$this->adv->id => null]]);
    }

    private function fakeClaude(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => "# EXCELENTÍSSIMO SENHOR JUIZ\n\n\${associado.nome_maiusculo}, CPF \${associado.cpf}, \${associado.graduacao}, vem propor a presente ação.\n\nTermos em que pede deferimento.\n\n\${advogado.nome} – \${advogado.oab}"]],
            'usage' => ['input_tokens' => 900, 'output_tokens' => 300]])]);
    }

    public function test_ia_redige_sem_receber_dados_pessoais_e_sistema_preenche(): void
    {
        $this->fakeClaude();
        $r = $this->actingAs($this->adv)->postJson(route('juridico.pecaia.gerar', $this->caso), ['instrucao' => 'Petição inicial de promoção', 'associado_id' => $this->assoc->id]);
        $r->assertOk();
        $html = $r->json('html');
        $this->assertStringContainsString('JOSÉ DA SILVA SOUZA', $html);
        $this->assertStringContainsString('529.982.247-25', $html);
        $this->assertStringContainsString('Dra. Advogada', $html);
        $this->assertStringContainsString('<h3', $html);

        Http::assertSent(function ($req) {
            $corpo = $req['messages'][0]['content'];

            return !str_contains($corpo, '52998224725') && !str_contains($corpo, '529.982.247-25') && !str_contains($corpo, 'JOSÉ DA SILVA SOUZA')
                && !str_contains($corpo, '7654321') && str_contains($corpo, '${associado.cpf}') && str_contains($req['system'], '[CONFERIR]');
        });
        $this->assertSame(0, Auditoria::where('evento', 'ia_dados_liberados')->count());

        // Guarda no caso como rascunho em Word
        $this->actingAs($this->adv)->post(route('juridico.pecaia.salvar', $this->caso), ['acao' => 'caso', 'titulo' => 'Petição inicial', 'conteudo' => $html])->assertSessionHas('success');
        $doc = Documento::where('caso_id', $this->caso->id)->latest('id')->firstOrFail();
        $this->assertSame('rascunho', $doc->status);
        $this->assertSame('ia', $doc->origem);
        $tmp = tempnam(sys_get_temp_dir(), 'd');
        file_put_contents($tmp, Storage::disk('documentos')->get($doc->arquivo));
        $z = new ZipArchive();
        $this->assertTrue($z->open($tmp) === true);
        $xml = $z->getFromName('word/document.xml');
        $this->assertStringContainsString('JOSÉ DA SILVA SOUZA', $xml);
        $this->assertStringContainsString('w:firstLine="851"', $xml); // recuo 1,5 cm
        $this->assertStringContainsString('Times New Roman', $xml);

        // Guarda como modelo: os dados do associado voltam a ser campos
        $this->actingAs($this->adv)->post(route('juridico.pecaia.salvar', $this->caso), ['acao' => 'modelo', 'titulo' => 'Inicial de promoção', 'categoria' => 'peticao_inicial', 'conteudo' => $html])->assertSessionHas('success');
        $m = Modelo::where('nome', 'Inicial de promoção')->firstOrFail();
        $this->assertStringContainsString('${associado.cpf}', $m->conteudo_html);
        $this->assertStringNotContainsString('529.982.247-25', $m->conteudo_html);
        $this->assertNull($m->arquivo_word);
    }

    public function test_liberacao_dos_dados_exige_motivo_perfil_e_fica_na_auditoria(): void
    {
        $this->fakeClaude();
        // sem motivo: recusa
        $this->actingAs($this->adv)->postJson(route('juridico.pecaia.gerar', $this->caso), ['instrucao' => 'x', 'liberar_dados' => true, 'motivo_liberacao' => 'curto'])->assertStatus(422);
        // com motivo: vai e fica registrado
        $this->actingAs($this->adv)->postJson(route('juridico.pecaia.gerar', $this->caso), ['instrucao' => 'Petição', 'liberar_dados' => true, 'motivo_liberacao' => 'Peça urgente com qualificação completa'])->assertOk();
        Http::assertSent(fn ($req) => str_contains($req['messages'][0]['content'], '529.982.247-25'));
        $aud = Auditoria::where('evento', 'ia_dados_liberados')->firstOrFail();
        $this->assertSame($this->adv->id, (int) $aud->user_id);
        $this->assertStringContainsString('Peça urgente', $aud->recurso_descricao);
        $this->assertStringContainsString('JOSÉ DA SILVA SOUZA', $aud->recurso_descricao);

        // Estagiário não libera
        $est = User::factory()->create(['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
        $est->assignRole('estagiario');
        $this->assertFalse(IaConfiguracao::atual()->podeLiberar($est));
    }

    public function test_resumo_no_nivel_1_esconde_nome_e_nivel_2_manda(): void
    {
        $this->fakeClaude();
        $this->actingAs($this->adv)->postJson(route('ia.gerar'), ['funcao' => 'resumir_caso', 'contexto_tipo' => 'juridico_caso', 'contexto_id' => $this->caso->id])->assertOk();
        Http::assertSent(fn ($req) => !str_contains($req['messages'][0]['content'], 'JOSÉ DA SILVA SOUZA') && str_contains($req['messages'][0]['content'], '[ASSOCIADO]'));

        IaConfiguracao::atual()->update(['nivel_dados' => 2]);
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'ok']], 'usage' => []])]);
        $this->actingAs($this->adv)->postJson(route('ia.gerar'), ['funcao' => 'resumir_caso', 'contexto_tipo' => 'juridico_caso', 'contexto_id' => $this->caso->id])->assertOk();
        Http::assertSent(fn ($req) => str_contains($req['messages'][0]['content'], 'JOSÉ DA SILVA SOUZA'));
    }

    public function test_modelo_em_texto_cadastra_e_gera_peca_sem_ia(): void
    {
        $this->actingAs($this->adv)->get(route('juridico.modelos.texto.novo'))->assertOk()->assertSee('${associado.nome}', false);
        $this->actingAs($this->adv)->post(route('juridico.modelos.texto.store'), ['nome' => 'Procuração simples', 'categoria' => 'procuracao',
            'conteudo_html' => '<h3>PROCURAÇÃO</h3><p>Outorgante: ${associado.nome}, CPF ${associado.cpf}.</p>', 'instrucoes_ia' => 'Poderes da cláusula ad judicia'])->assertRedirect();
        $m = Modelo::where('nome', 'Procuração simples')->firstOrFail();
        $this->assertSame(['associado.nome', 'associado.cpf'], $m->campos);

        $this->actingAs($this->adv)->post(route('juridico.documentos.peca', $this->caso), ['modelo_id' => $m->id, 'associado_id' => $this->assoc->id, 'versao' => 'word'])->assertSessionHas('success');
        $doc = Documento::where('caso_id', $this->caso->id)->latest('id')->firstOrFail();
        $tmp = tempnam(sys_get_temp_dir(), 'd');
        file_put_contents($tmp, Storage::disk('documentos')->get($doc->arquivo));
        $z = new ZipArchive();
        $z->open($tmp);
        $this->assertStringContainsString('529.982.247-25', $z->getFromName('word/document.xml'));
    }

    public function test_conector_respeita_nivel_e_liberacao(): void
    {
        $sec = User::factory()->create(['name' => 'Secretário', 'two_factor_confirmed_at' => now()]);
        $sec->assignRole('moderador');
        [, $chave] = IaConectorToken::gerar($sec, 'Claude', 90);
        $chamar = fn (array $args) => $this->postJson('/api/mcp/' . $chave, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'ver_associado', 'arguments' => $args]]);

        $t = $chamar(['id' => $this->assoc->id])->json('result.content.0.text');
        $this->assertStringNotContainsString('7654321', $t);        // matrícula escondida no nível 1
        $this->assertStringContainsString('não liberados', $t);

        $r = $chamar(['id' => $this->assoc->id, 'liberar_dados_pessoais' => true]);
        $r->assertJsonPath('result.isError', true);                  // sem motivo

        $t = $chamar(['id' => $this->assoc->id, 'liberar_dados_pessoais' => true, 'motivo' => 'Preencher requerimento ao Comando'])->json('result.content.0.text');
        $this->assertStringContainsString('529.982.247-25', $t);
        $this->assertDatabaseHas('auditorias', ['evento' => 'ia_dados_liberados', 'user_id' => $sec->id]);
    }
}
