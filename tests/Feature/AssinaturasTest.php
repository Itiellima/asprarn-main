<?php

namespace Tests\Feature;

use App\Models\AssinaturaDocumento;
use App\Models\Auditoria;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AssinaturasTest extends TestCase
{
    use RefreshDatabase;

    private const RUK = 'https://ruk.teste';

    private User $gestor;
    private User $conselheiro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('documentos');
        Storage::fake('local'); // para provar que nada vai para o disco do container
        config(['services.ruk_sign.url' => self::RUK, 'services.ruk_sign.key' => 'chave-de-teste', 'services.ruk_sign.conta' => 'user']);

        $this->gestor = User::factory()->create(['name' => 'Secretaria', 'email' => 'secretaria@teste.br']);
        $this->gestor->assignRole('admin');

        $this->conselheiro = User::factory()->create(['name' => 'Conselheiro', 'email' => 'conselheiro@teste.br']);
        $this->conselheiro->assignRole('conselho_fiscal');
    }

    private function pdf(string $extra = ''): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('doc.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\n{$extra}\n%%EOF");
    }

    private function criar(string $provedor, array $signatarios, array $extra = []): AssinaturaDocumento
    {
        $this->actingAs($this->gestor)->post('/assinaturas', [
            'titulo' => 'Ata da reunião de dezembro',
            'provedor' => $provedor,
            'arquivo' => $this->pdf(),
            'seguir_ordem' => '1',
            'signatarios' => $signatarios,
        ] + $extra)->assertSessionHasNoErrors()->assertRedirect();

        return AssinaturaDocumento::latest('id')->firstOrFail();
    }

    public function test_envia_para_a_ruk_com_a_chave_e_as_etapas(): void
    {
        Http::fake([self::RUK . '/documents/create-document' => Http::response(['success' => true, 'document_id' => 'doc-123'])]);

        $doc = $this->criar('ruk', [
            ['user_id' => $this->conselheiro->id],
            ['nome' => 'Testemunha de Fora', 'email' => 'fora@teste.br', 'telefone' => '(84) 99999-0000', 'papel' => 'WITNESS', 'whatsapp' => '1'],
        ], ['verificacao' => 'SELFIE']);

        $this->assertSame('rascunho', $doc->status);
        $this->assertSame('Conselheiro', $doc->signatarios[0]->nome);
        $this->assertSame('conselheiro@teste.br', $doc->signatarios[0]->email);
        Storage::disk('documentos')->assertExists($doc->arquivo_original);
        // No SeaweedFS (bucket documentos), nunca no disco local, que se perde no deploy
        Storage::disk('local')->assertMissing($doc->arquivo_original);

        $this->actingAs($this->gestor)->post("/assinaturas/{$doc->id}/enviar")->assertSessionHas('success');

        $doc->refresh();
        $this->assertSame('enviado', $doc->status);
        $this->assertSame('doc-123', $doc->ruk_document_id);

        Http::assertSent(function (HttpRequest $r) {
            if ($r->url() !== self::RUK . '/documents/create-document') {
                return false;
            }
            $campos = collect($r->data())->keyBy('name');
            $etapas = json_decode($campos['steps']['contents'], true);

            return $r->hasHeader('x-api-key', 'chave-de-teste')
                && $campos['title']['contents'] === 'Ata da reunião de dezembro'
                && $campos['is_follow_filling_order']['contents'] === 'true'
                && str_starts_with($campos['files']['contents'], '%PDF')
                && $etapas[0]['email'] === 'conselheiro@teste.br' && $etapas[0]['role'] === 'SIGNER' && $etapas[0]['verification_type'] === 'SELFIE'
                && $etapas[1]['phone_number'] === '5584999990000' && $etapas[1]['whatsapp'] === true && $etapas[1]['role'] === 'WITNESS';
        });

        $this->assertTrue(Auditoria::where('evento', 'assinatura_enviada')->exists());
    }

    public function test_sincronizacao_guarda_o_pdf_assinado_quando_conclui(): void
    {
        Http::fake([
            self::RUK . '/documents/create-document' => Http::response(['success' => true, 'document_id' => 'doc-9']),
            // Formato real da RUK (22/12/2026): status em texto, sem "step", dentro de {documents: [...]}
            self::RUK . '/documents/list-documents-by-user*' => Http::sequence()
                ->push(['success' => true, 'documents' => [['id' => 'doc-9', 'status' => 'Enviado para assinatura', 'concluded_at' => null, 'steps' => []]]])
                ->push(['success' => true, 'documents' => [['id' => 'doc-9', 'status' => 'Concluído', 'concluded_at' => '2026-12-22T16:22:42.099Z', 'steps' => []]]]),
            // Links: {success, document: {...}}
            self::RUK . '/documents/get-valid-documents-link-by-user*' => Http::response(['success' => true, 'document' => [
                'id' => 'doc-9', 'title' => 'x', 'result_file' => 'https://arquivos.teste/assinado.pdf',
                'merged_audit_file' => 'https://arquivos.teste/auditoria.pdf', 'result_audit_file' => 'https://arquivos.teste/a.pdf',
            ]]),
            'https://arquivos.teste/assinado.pdf' => Http::response('%PDF-1.7 assinado'),
            'https://arquivos.teste/auditoria.pdf' => Http::response('%PDF-1.7 com auditoria'),
        ]);

        $doc = $this->criar('ruk', [['user_id' => $this->conselheiro->id]]);
        $this->actingAs($this->gestor)->post("/assinaturas/{$doc->id}/enviar");

        // 1ª consulta: ainda aguardando
        $this->artisan('assinaturas:sincronizar')->assertSuccessful();
        $this->assertSame('enviado', $doc->fresh()->status);

        // 2ª consulta (botão "Atualizar agora"): concluído, PDFs guardados
        $this->actingAs($this->gestor)->post("/assinaturas/{$doc->id}/atualizar")->assertSessionHas('success', fn ($m) => str_contains($m, 'Concluído'));

        $doc->refresh();
        $this->assertSame('concluido', $doc->status);
        $this->assertSame(hash('sha256', '%PDF-1.7 assinado'), $doc->hash_assinado);
        Storage::disk('documentos')->assertExists($doc->arquivo_assinado);
        Storage::disk('documentos')->assertExists($doc->arquivo_auditoria);
        $this->assertNotNull($doc->signatarios()->first()->assinado_em);

        $this->actingAs($this->gestor)->get("/assinaturas/{$doc->id}/baixar/assinado")->assertOk();
    }

    public function test_linhas_em_branco_do_formulario_sao_ignoradas(): void
    {
        // Como o navegador manda: as 3 linhas, as vazias com campos em branco e o papel preenchido
        $vazia = ['user_id' => '', 'nome' => '', 'email' => '', 'telefone' => '', 'papel' => 'SIGNER'];

        $doc = $this->criar('govbr', [
            ['user_id' => (string) $this->conselheiro->id, 'nome' => '', 'email' => '', 'telefone' => '', 'papel' => 'SIGNER'],
            $vazia,
            $vazia,
        ]);
        $this->assertSame(1, $doc->signatarios()->count());

        // Linha com e-mail mas sem usuário nem nome: mensagem em português
        $this->actingAs($this->gestor)->post('/assinaturas', [
            'titulo' => 'Ata', 'provedor' => 'ruk', 'arquivo' => $this->pdf(),
            'signatarios' => [['user_id' => (string) $this->conselheiro->id] + $vazia, ['email' => 'fora@teste.br'] + $vazia, $vazia],
        ])->assertSessionHasErrors(['signatarios.1.nome' => 'Signatário 2: escolha um usuário ou informe o nome da pessoa de fora.']);

        // Só linhas vazias
        $this->actingAs($this->gestor)->post('/assinaturas', [
            'titulo' => 'Ata', 'provedor' => 'ruk', 'arquivo' => $this->pdf(), 'signatarios' => [$vazia, $vazia, $vazia],
        ])->assertSessionHasErrors(['signatarios' => 'Informe pelo menos um signatário.']);

        $this->assertSame(1, AssinaturaDocumento::count());
    }

    public function test_signatarios_repetidos_sao_recusados_antes_de_salvar(): void
    {
        Http::fake();

        $casos = [
            'o mesmo usuário' => [['user_id' => $this->conselheiro->id], ['user_id' => $this->conselheiro->id]],
            'o mesmo e-mail' => [['user_id' => $this->conselheiro->id], ['nome' => 'Outro', 'email' => 'CONSELHEIRO@teste.br ']],
            'o mesmo celular' => [['nome' => 'A', 'telefone' => '(84) 99999-0000'], ['nome' => 'B', 'telefone' => '5584999990000']],
        ];

        foreach ($casos as $motivo => $signatarios) {
            $this->actingAs($this->gestor)->post('/assinaturas', [
                'titulo' => 'Ata', 'provedor' => 'ruk', 'arquivo' => $this->pdf(), 'signatarios' => $signatarios,
            ])->assertSessionHas('error', fn ($m) => str_contains($m, $motivo) && str_contains($m, 'Os signatários 1'));
        }

        $this->assertSame(0, AssinaturaDocumento::count());
        Http::assertNothingSent();
    }

    public function test_rascunho_pode_ser_excluido_mas_documento_enviado_nao(): void
    {
        Http::fake([self::RUK . '/documents/create-document' => Http::response(['message' => 'erro'], 400)]);

        // Rascunho que deu erro na RUK: exclui o registro e o PDF
        $doc = $this->criar('ruk', [['user_id' => $this->conselheiro->id]]);
        $this->actingAs($this->gestor)->post("/assinaturas/{$doc->id}/enviar")->assertSessionHas('error');
        $this->assertSame('erro', $doc->fresh()->status);

        // Quem não é gestor é barrado (o sistema redireciona) e o documento continua lá
        $this->assertContains($this->actingAs($this->conselheiro)->delete("/assinaturas/{$doc->id}")->status(), [302, 403]);
        $this->assertNotNull($doc->fresh());

        $this->actingAs($this->gestor)->delete("/assinaturas/{$doc->id}")
            ->assertRedirect('/assinaturas')->assertSessionHas('success');
        $this->assertNull(AssinaturaDocumento::find($doc->id));
        $this->assertSame(0, \App\Models\AssinaturaSignatario::count());
        Storage::disk('documentos')->assertMissing($doc->arquivo_original);
        $this->assertTrue(Auditoria::where('evento', 'excluido')->where('recurso_id', $doc->id)->exists());

        // Já enviado (gov.br liberado): não exclui
        $enviado = $this->criar('govbr', [['user_id' => $this->conselheiro->id]]);
        $this->actingAs($this->gestor)->post("/assinaturas/{$enviado->id}/enviar");
        $this->actingAs($this->gestor)->delete("/assinaturas/{$enviado->id}")
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'ainda não foi enviado'));
        $this->assertNotNull($enviado->fresh());
    }

    public function test_resposta_da_ruk_com_outro_documento_nao_e_usada(): void
    {
        Http::fake([
            self::RUK . '/documents/list-documents-by-user*' => Http::response([['id' => 'outro-doc', 'status' => 2, 'step' => 2]]),
            self::RUK . '/documents/get-valid-documents-link-by-user*' => Http::response([[
                'id' => 'outro-doc', 'title' => 'x', 'result_file' => 'https://arquivos.teste/outro.pdf',
                'merged_audit_file' => 'https://arquivos.teste/outro-a.pdf', 'result_audit_file' => 'https://arquivos.teste/o.pdf',
            ]]),
        ]);

        $ruk = app(\App\Services\Assinaturas\RukSignClient::class);

        $this->assertSame([], $ruk->links('doc-9'));
        $this->expectException(\DomainException::class);
        $ruk->consultar('doc-9');
    }

    public function test_status_da_ruk_em_numero_ou_texto(): void
    {
        $ruk = app(\App\Services\Assinaturas\RukSignClient::class);
        $casos = [
            [2, null, 2], ['Concluído', null, 2], ['CONCLUIDO', null, 2], ['Rascunho', null, 0],
            ['Enviado para assinatura', null, 1], ['Rejeitado', null, 4], ['Bloqueado', null, 3],
            ['Algo novo', '2026-12-22T16:22:42Z', 2], // desconhecido, mas com data de conclusão
        ];

        $respostas = Http::sequence();
        foreach ($casos as [$status, $concluido]) {
            $respostas->push(['documents' => [['id' => 'd1', 'status' => $status, 'concluded_at' => $concluido]]]);
        }
        $respostas->push(['documents' => [['id' => 'd1', 'status' => 'Algo novo']]]);
        Http::fake([self::RUK . '/documents/list-documents-by-user*' => $respostas]);

        foreach ($casos as [$status, , $esperado]) {
            $this->assertSame($esperado, $ruk->consultar('d1')['status'], "status {$status}");
        }

        // Desconhecido e sem data de conclusão: erro visível
        try {
            $ruk->consultar('d1');
            $this->fail('Deveria recusar situação desconhecida');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('situação desconhecida', $e->getMessage());
        }
    }

    public function test_conta_da_ruk_invalida_da_mensagem_clara(): void
    {
        Http::fake();
        config(['services.ruk_sign.conta' => 'costumer']);

        try {
            app(\App\Services\Assinaturas\RukSignClient::class)->consultar('d1');
            $this->fail('Deveria recusar RUK_SIGN_CONTA inválida');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('RUK_SIGN_CONTA', $e->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_lembrete_usa_a_unica_rota_da_ruk(): void
    {
        Http::fake([self::RUK . '/documents/resend-document-step-by-customer' => Http::response(['success' => true])]);

        app(\App\Services\Assinaturas\RukSignClient::class)->reenviarLembrete('doc-9');

        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::RUK . '/documents/resend-document-step-by-customer'
            && $r['document_id'] === 'doc-9');
    }

    public function test_n8n_pode_chamar_a_sincronizacao(): void
    {
        Http::fake();
        config(['services.n8n.token' => 'token-n8n']);

        $this->postJson('/api/assinaturas/sincronizar')->assertStatus(401);
        $this->postJson('/api/assinaturas/sincronizar', [], ['x-api-key' => 'token-n8n'])
            ->assertOk()->assertJson(['status' => 'ok', 'consultados' => 0]);
    }

    public function test_erros_da_ruk_aparecem_em_portugues(): void
    {
        Http::fake([self::RUK . '/documents/create-document' => Http::response(['message' => 'limit'], 403)]);

        $doc = $this->criar('ruk', [['user_id' => $this->conselheiro->id]]);
        $this->actingAs($this->gestor)->post("/assinaturas/{$doc->id}/enviar")
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'limite do plano'));

        $this->assertSame('erro', $doc->fresh()->status);

        // Sem chave configurada
        config(['services.ruk_sign.key' => null]);
        $this->actingAs($this->gestor)->post("/assinaturas/{$doc->id}/enviar")
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'RUK_SIGN_API_KEY'));
    }

    public function test_ruk_exige_email_ou_celular(): void
    {
        $this->actingAs($this->gestor)->post('/assinaturas', [
            'titulo' => 'Sem contato',
            'provedor' => 'ruk',
            'arquivo' => $this->pdf(),
            'signatarios' => [['nome' => 'Fulano']],
        ])->assertSessionHas('error', fn ($m) => str_contains($m, 'e-mail ou o celular'));

        $this->assertSame(0, AssinaturaDocumento::count());
    }

    public function test_fluxo_govbr_na_ordem(): void
    {
        Http::fake();
        $segundo = User::factory()->create(['name' => 'Conselheira Dois']);
        $segundo->assignRole('conselho_fiscal');

        $doc = $this->criar('govbr', [['user_id' => $this->conselheiro->id], ['user_id' => $segundo->id]]);
        $this->actingAs($this->gestor)->post("/assinaturas/{$doc->id}/enviar")->assertSessionHas('success');
        Http::assertNothingSent();

        [$s1, $s2] = $doc->fresh()->signatarios->all();

        // O conselheiro vê o aviso e o documento
        $this->actingAs($this->conselheiro)->get('/minhas-assinaturas')->assertOk()->assertSee('Ata da reunião de dezembro');
        $this->actingAs($this->conselheiro)->get("/assinaturas/{$doc->id}")->assertOk()->assertSee('assinador do gov.br');

        // O segundo não pode assinar antes do primeiro
        $this->actingAs($segundo)->post("/assinaturas/{$doc->id}/govbr/{$s2->id}", ['arquivo' => $this->pdf('/ByteRange [0 1 2 3]')])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'ordem'));

        // PDF sem assinatura digital é recusado
        $this->actingAs($this->conselheiro)->post("/assinaturas/{$doc->id}/govbr/{$s1->id}", ['arquivo' => $this->pdf('sem assinatura')])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'não tem assinatura digital'));

        // Outra pessoa (sem ser gestor) não envia pelo signatário
        $this->actingAs($segundo)->post("/assinaturas/{$doc->id}/govbr/{$s1->id}", ['arquivo' => $this->pdf('/ByteRange [1]')])
            ->assertSessionHas('error');

        $this->actingAs($this->conselheiro)->post("/assinaturas/{$doc->id}/govbr/{$s1->id}", ['arquivo' => $this->pdf('/ByteRange [0 10 20 30] a')])
            ->assertSessionHas('success');
        $this->assertSame('enviado', $doc->fresh()->status);

        // O mesmo arquivo de novo é recusado
        $this->actingAs($segundo)->post("/assinaturas/{$doc->id}/govbr/{$s2->id}", ['arquivo' => $this->pdf('/ByteRange [0 10 20 30] a')])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'igual'));

        $this->actingAs($segundo)->post("/assinaturas/{$doc->id}/govbr/{$s2->id}", ['arquivo' => $this->pdf('/ByteRange [0 10 20 30] a /ByteRange [0 40 50 60] b')])
            ->assertSessionHas('success');

        $doc->refresh();
        $this->assertSame('concluido', $doc->status);
        $this->assertSame($s2->fresh()->arquivo_govbr, $doc->arquivo_assinado);
        $this->assertSame(2, Auditoria::where('evento', 'assinou')->count());
    }

    public function test_govbr_exige_usuarios_cadastrados(): void
    {
        $this->actingAs($this->gestor)->post('/assinaturas', [
            'titulo' => 'x',
            'provedor' => 'govbr',
            'arquivo' => $this->pdf(),
            'signatarios' => [['nome' => 'De Fora', 'email' => 'fora@teste.br']],
        ])->assertSessionHas('error', fn ($m) => str_contains($m, 'usuário cadastrado'));
    }

    public function test_quem_acessa(): void
    {
        $doc = $this->criar('govbr', [['user_id' => $this->conselheiro->id]]);
        $estranho = User::factory()->create();
        $estranho->assignRole('associado');

        $this->actingAs($estranho)->get("/assinaturas/{$doc->id}")->assertForbidden();
        $this->actingAs($estranho)->get("/assinaturas/{$doc->id}/baixar/original")->assertForbidden();
        // Páginas dos gestores: quem não tem o perfil é barrado (o sistema redireciona)
        $this->assertContains($this->actingAs($estranho)->get('/assinaturas')->status(), [302, 403]);
        $this->assertContains($this->actingAs($this->conselheiro)->get('/assinaturas')->status(), [302, 403]);
        $this->actingAs($this->conselheiro)->get("/assinaturas/{$doc->id}/baixar/original")->assertOk();
        $this->actingAs($this->gestor)->get('/assinaturas')->assertOk()->assertSee('Ata da reunião de dezembro');
        $this->actingAs($this->gestor)->get('/assinaturas/novo')->assertOk();
    }

    public function test_arquivo_que_nao_e_pdf_e_recusado(): void
    {
        $this->actingAs($this->gestor)->post('/assinaturas', [
            'titulo' => 'x',
            'provedor' => 'ruk',
            'arquivo' => UploadedFile::fake()->createWithContent('a.pdf', 'não sou pdf'),
            'signatarios' => [['user_id' => $this->conselheiro->id]],
        ])->assertSessionHas('error', fn ($m) => str_contains($m, 'PDF'));
    }

    public function test_testar_conexao(): void
    {
        Http::fake([
            self::RUK . '/test' => Http::response(['name' => 'ASPRA PM/RN']),
            self::RUK . '/documents/account-status' => Http::response(['active' => true]),
        ]);

        $this->actingAs($this->gestor)->post('/assinaturas/testar-conexao')
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'ASPRA PM/RN') && str_contains($m, 'ativo'));
    }
}
