<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\Auditoria;
use App\Models\Juridico\Caso;
use App\Models\Juridico\Documento;
use App\Models\Juridico\Modelo;
use App\Models\Juridico\TipoCaso;
use App\Models\User;
use App\Services\Juridico\CasoService;
use App\Services\Juridico\GeradorPeca;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class JuridicoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('documentos');
        Storage::fake('local'); // para provar que nada vai para o disco do container
    }

    private function usuario(string $perfil, array $extra = []): User
    {
        $u = User::factory()->create($extra + ['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
        $u->assignRole($perfil);

        return $u;
    }

    private function associado(string $cpf = '11122233344', string $nome = 'JOSÉ DA SILVA'): Associado
    {
        $a = Associado::forceCreate(['nome' => $nome, 'cpf' => $cpf, 'graduacao' => '3º Sgt', 'matricula' => '1234567']);
        $a->contato()->create(['tel_celular' => '84999990000']);

        return $a;
    }

    private function tipo(string $categoria = 'individual'): TipoCaso
    {
        return TipoCaso::where('categoria', $categoria)->firstOrFail();
    }

    private function caso(User $u, array $extra = []): Caso
    {
        return app(CasoService::class)->abrir($u, $extra + ['tipo_id' => $this->tipo()->id, 'titulo' => 'Caso de teste', 'associados' => [], 'responsaveis' => []]);
    }

    /** .docx mínimo; $corpo é XML de parágrafos */
    private function docx(string $corpo): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'dx') . '.docx';
        $z = new ZipArchive();
        $z->open($tmp, ZipArchive::CREATE);
        $z->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $z->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $z->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>' . $corpo . '</w:body></w:document>');
        $z->close();

        return $tmp;
    }

    private function textoDocx(string $conteudo): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'rd');
        file_put_contents($tmp, $conteudo);
        $z = new ZipArchive();
        $z->open($tmp);

        return strip_tags($z->getFromName('word/document.xml'));
    }

    public function test_numeracao_dos_casos_e_execucao_exige_acao_coletiva(): void
    {
        $adv = $this->usuario('advogado', ['oab' => '18314']);
        $c1 = $this->caso($adv);
        $c2 = $this->caso($adv);
        $ano = now()->year;
        $this->assertSame("JUR-000001/{$ano}", $c1->numero);
        $this->assertSame("JUR-000002/{$ano}", $c2->numero);

        $this->actingAs($adv)->post(route('juridico.casos.store'), ['tipo_id' => $this->tipo('execucao')->id, 'titulo' => 'Execução'])
            ->assertSessionHas('error');
        $this->assertSame(2, Caso::count());
    }

    public function test_abrir_caso_pela_tela_com_cpf(): void
    {
        $adv = $this->usuario('advogado', ['oab' => '18314']);
        $a = $this->associado();
        $this->actingAs($adv)->post(route('juridico.casos.store'), [
            'tipo_id' => $this->tipo()->id, 'titulo' => 'Revisão de proventos', 'cpfs' => '111.222.333-44', 'responsaveis' => [$adv->id],
            'numero_processo' => '08012345620268200001',
        ])->assertRedirect();

        $caso = Caso::first();
        $this->assertTrue($caso->associados->contains($a));
        $this->assertSame('advogado', $caso->responsaveis->first()->pivot->papel);
        $this->assertSame('0801234-56.2026.8.20.0001', $caso->numero_processo);

        $this->actingAs($adv)->post(route('juridico.casos.store'), ['tipo_id' => $this->tipo()->id, 'titulo' => 'X', 'cpfs' => '99988877766'])
            ->assertSessionHas('error');
    }

    public function test_caso_sigiloso_so_para_responsaveis_e_gestores(): void
    {
        $adv = $this->usuario('advogado', ['oab' => '1']);
        $outro = $this->usuario('advogado', ['oab' => '2']);
        $pres = $this->usuario('presidente');
        $caso = $this->caso($adv, ['sigiloso' => true, 'responsaveis' => [$adv->id => null]]);

        $this->actingAs($adv)->get(route('juridico.casos.show', $caso))->assertOk();
        $this->actingAs($pres)->get(route('juridico.casos.show', $caso))->assertOk();
        $this->actingAs($outro)->get(route('juridico.casos.show', $caso))->assertForbidden();
        $this->actingAs($outro)->get(route('juridico.casos.index'))->assertOk()->assertDontSee($caso->numero);
    }

    public function test_estagiario_nao_assina_sozinho(): void
    {
        $adv = $this->usuario('advogado', ['oab' => '18314']);
        $est = $this->usuario('estagiario');
        $caso = $this->caso($adv, ['responsaveis' => [$adv->id => null, $est->id => null]]);

        $this->actingAs($est)->post(route('juridico.documentos.store', $caso), [
            'arquivos' => [UploadedFile::fake()->createWithContent('peticao.pdf', "%PDF-1.4\n%teste\n")], 'categoria' => 'peca', 'titulo' => 'Petição inicial',
        ])->assertSessionHas('success');
        $doc = Documento::first();
        $this->assertSame('rascunho', $doc->status);

        $this->actingAs($est)->post(route('juridico.documentos.assinar', $doc), ['senha' => 'errada'])->assertSessionHas('error');
        $this->actingAs($est)->post(route('juridico.documentos.assinar', $doc), ['senha' => 'password'])->assertSessionHas('success');
        $this->assertSame('rascunho', $doc->fresh()->status, 'Só com a assinatura do estagiário a peça continua rascunho');

        $this->actingAs($adv)->post(route('juridico.documentos.assinar', $doc), ['senha' => 'password'])->assertSessionHas('success');
        $this->assertSame('assinado', $doc->fresh()->status);
        $this->assertSame(2, $doc->assinaturas()->count());
        $this->assertTrue(Auditoria::where('evento', 'assinou')->exists());
    }

    public function test_secretaria_nao_assina_e_estranho_nao_age(): void
    {
        $adv = $this->usuario('advogado', ['oab' => '1']);
        $sec = $this->usuario('secretaria_juridica');
        $caso = $this->caso($adv, ['responsaveis' => [$adv->id => null]]);
        $doc = app(CasoService::class)->enviarDocumento($adv, $caso, UploadedFile::fake()->createWithContent('p.pdf', "%PDF-1.4\n"), ['categoria' => 'peca', 'titulo' => 'Peça']);

        $this->actingAs($sec)->post(route('juridico.documentos.assinar', $doc), ['senha' => 'password'])->assertSessionHas('error');
        $this->assertSame(0, $doc->assinaturas()->count());
    }

    public function test_arquivo_disfarcado_e_recusado(): void
    {
        $adv = $this->usuario('advogado', ['oab' => '1']);
        $caso = $this->caso($adv, ['responsaveis' => [$adv->id => null]]);
        $this->actingAs($adv)->post(route('juridico.documentos.store', $caso), [
            'arquivos' => [UploadedFile::fake()->createWithContent('rg.pdf', '<?php echo 1;')], 'categoria' => 'documento_pessoal',
        ])->assertSessionHas('error');
        $this->assertSame(0, Documento::count());
    }

    public function test_gerar_peca_com_campo_partido_pelo_word(): void
    {
        $adv = $this->usuario('advogado', ['name' => 'Eduardo Canuto de Oliveira', 'oab' => '18314', 'oab_uf' => 'RN']);
        $a = $this->associado();
        $caso = $this->caso($adv, ['associados' => [$a->id], 'responsaveis' => [$adv->id => null], 'numero_processo' => '0838522-63.2023.8.20.5001']);

        // "${associado.nome}" partido em três runs, como o Word costuma gravar
        $corpo = '<w:p><w:r><w:t>Autor: </w:t></w:r><w:r><w:t>${asso</w:t></w:r><w:r><w:rPr><w:b/></w:rPr><w:t>ciado.nome}</w:t></w:r>'
            . '<w:r><w:t>, CPF ${associado.cpf}, processo ${caso.processo}, RG ${associado.rg}. ${advogado.nome} – ${advogado.oab}</w:t></w:r></w:p>';
        $arq = $this->docx($corpo);
        $this->actingAs($adv)->post(route('juridico.modelos.store'), [
            'nome' => 'Inicial teste', 'categoria' => 'peticao_inicial',
            'arquivo_word' => new UploadedFile($arq, 'modelo.docx', null, null, true),
        ])->assertSessionHas('success');
        $modelo = Modelo::first();
        $this->assertContains('associado.nome', $modelo->campos);

        $this->actingAs($adv)->post(route('juridico.documentos.peca', $caso), ['modelo_id' => $modelo->id, 'versao' => 'word'])
            ->assertSessionHas('success')->assertSessionHas('aviso');

        $doc = Documento::where('origem', 'modelo')->first();
        $this->assertSame('rascunho', $doc->status);
        $texto = $this->textoDocx(Storage::disk('documentos')->get($doc->arquivo));
        $this->assertStringContainsString('Autor: JOSÉ DA SILVA, CPF 111.222.333-44, processo 0838522-63.2023.8.20.5001, RG ________.', $texto);
        $this->assertStringContainsString('Eduardo Canuto de Oliveira – OAB/RN 18.314', $texto);
    }

    public function test_triagem_pelo_link_com_cpf(): void
    {
        $adv = $this->usuario('advogado', ['oab' => '1']);
        $a = $this->associado();
        $tipo = $this->tipo('administrativa');
        $caso = app(CasoService::class)->abrir($adv, ['tipo_id' => $tipo->id, 'titulo' => 'Defesa em PAD', 'associados' => [$a->id], 'responsaveis' => [$adv->id => null]]);

        $this->actingAs($adv)->post(route('juridico.casos.triagem', $caso), ['associado_id' => $a->id])->assertSessionHas('link_triagem');
        $url = session('link_triagem')['url'];
        $token = basename($url);
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $this->get($url)->assertOk()->assertSee('Confirme quem é você');
        $this->post(route('juridico.triagem.confirmar', $token), ['cpf' => '000.000.000-00'])->assertSessionHas('error');
        $this->post(route('juridico.triagem.responder', $token), ['aceite' => 1])->assertForbidden();

        $this->post(route('juridico.triagem.confirmar', $token), ['cpf' => '111.222.333-44'])->assertRedirect();
        $this->get($url)->assertSee('Perguntas')->assertSee('sistema automático');

        $respostas = collect($tipo->perguntas)->map(fn ($p) => $p['tipo'] === 'data' ? '2026-12-01' : 'Resposta')->all();
        $this->post(route('juridico.triagem.responder', $token), [
            'respostas' => $respostas, 'depoimento' => 'Fui notificado no quartel.', 'aceite' => 1,
            'docs' => [0 => UploadedFile::fake()->createWithContent('notificacao.pdf', "%PDF-1.4\n")],
        ])->assertRedirect()->assertSessionHas('success');

        $t = $caso->triagens()->first();
        $this->assertSame('respondida', $t->status);
        $this->assertSame('Fui notificado no quartel.', $t->depoimento);
        $this->assertSame(1, $caso->documentos()->where('origem', 'triagem')->count());
        $this->get($url)->assertSee('Recebemos suas informações');

        // o banco guarda só o código embaralhado
        $this->assertNotSame($token, $t->token_hash);
        $this->get('/triagem/' . str_repeat('a', 40))->assertSee('não está mais valendo');
    }

    public function test_pasta_para_protocolo_em_ordem(): void
    {
        $adv = $this->usuario('advogado', ['oab' => '1']);
        $caso = $this->caso($adv, ['responsaveis' => [$adv->id => null]]);
        $s = app(CasoService::class);
        $rg = $s->enviarDocumento($adv, $caso, UploadedFile::fake()->createWithContent('rg.pdf', "%PDF-1.4\nrg"), ['categoria' => 'documento_pessoal', 'titulo' => 'RG']);
        $pi = $s->enviarDocumento($adv, $caso, UploadedFile::fake()->createWithContent('pi.pdf', "%PDF-1.4\npi"), ['categoria' => 'peca', 'titulo' => 'Petição inicial']);
        $foto = $s->enviarDocumento($adv, $caso, UploadedFile::fake()->createWithContent('f.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==')), ['categoria' => 'prova', 'titulo' => 'Foto']);

        $this->actingAs($adv)->post(route('juridico.documentos.organizar', $caso), ['ordem' => [$pi->id => 1, $rg->id => 2, $foto->id => '']])->assertSessionHas('success');
        $pasta = $s->pastaProtocolo($caso);
        $this->assertSame(['01 - Petição inicial.pdf', '02 - RG.pdf'], $pasta->pluck('nome_protocolo')->all());
        $this->assertContains('peça ainda sem assinatura de advogado', $pasta[0]->avisos);

        $r = $this->actingAs($adv)->get(route('juridico.documentos.zip', $caso));
        $r->assertOk();
        $z = new ZipArchive();
        $z->open($r->baseResponse->getFile()->getPathname());
        $this->assertSame("%PDF-1.4\npi", $z->getFromName('01 - Petição inicial.pdf'));
        $this->assertNotFalse($z->getFromName('00 - Indice.txt'));
    }

    public function test_dados_do_associado_so_leitura_e_consulta_auditada(): void
    {
        $est = $this->usuario('estagiario');
        $a = $this->associado();
        $this->actingAs($est)->get(route('juridico.associados.index', ['q' => 'JOSÉ']))->assertOk()->assertSee('JOSÉ DA SILVA');
        $this->actingAs($est)->get(route('juridico.associados.show', $a))->assertOk()->assertSee('111.222.333-44');
        $this->assertTrue(Auditoria::where('evento', 'acessou_dados')->where('recurso_id', $a->id)->exists());
        $this->actingAs($est)->put('/juridico/associados/' . $a->id, ['nome' => 'Outro'])->assertStatus(405);
        $this->actingAs($est)->get(route('juridico.tipos.index'))->assertRedirect(route('index')); // sem o perfil: volta ao início
        $this->actingAs($est)->get(route('associado.index'))->assertRedirect(route('index')); // cadastro geral da ASPRA não é do jurídico
    }

    public function test_advogado_sem_duas_etapas_e_bloqueado(): void
    {
        $adv = User::factory()->create(['oab' => '1']);
        $adv->assignRole('advogado');
        $this->actingAs($adv)->get(route('juridico.casos.index'))->assertRedirect(route('profile.show'));
    }


    public function test_telas_principais_abrem(): void
    {
        $pres = $this->usuario('presidente');
        $a = $this->associado();
        $caso = $this->caso($pres, ['associados' => [$a->id]]);
        foreach ([route('juridico.painel'), route('juridico.casos.index'), route('juridico.casos.index', ['ver' => 'quadro']), route('juridico.casos.create'),
                     route('juridico.casos.show', $caso), route('juridico.associados.index', ['q' => 'JOSÉ']), route('juridico.associados.show', $a),
                     route('juridico.modelos.index'), route('juridico.tipos.index'), route('juridico.equipe.index')] as $url) {
            $this->actingAs($pres)->get($url)->assertOk();
        }
    }

    // ================================================================= integração com o sistema da ASPRA

    public function test_cpf_com_mascara_no_cadastro_e_encontrado(): void
    {
        $adv = $this->usuario('advogado', ['oab' => '1']);
        $a = $this->associado('111.222.333-44'); // cadastro antigo, com pontos e traço
        $this->actingAs($adv)->post(route('juridico.casos.store'), [
            'tipo_id' => $this->tipo()->id, 'titulo' => 'Caso', 'cpfs' => '11122233344', 'responsaveis' => [$adv->id],
        ])->assertRedirect()->assertSessionMissing('error');
        $caso = Caso::firstOrFail();
        $this->assertTrue($caso->associados->contains($a));

        $outro = $this->associado('555.666.777-88', 'MARIA');
        $this->actingAs($adv)->post(route('juridico.casos.vincular', $caso), ['cpf' => '55566677788', 'papel' => 'autor'])->assertSessionHas('success');
        $this->assertTrue($caso->fresh()->associados->contains($outro));
        $this->actingAs($adv)->get(route('juridico.associados.index', ['q' => '555.666.777-88']))->assertSee('MARIA');
    }

    public function test_arquivos_vao_para_o_disco_documentos(): void
    {
        $adv = $this->usuario('advogado', ['oab' => '1']);
        $caso = $this->caso($adv, ['responsaveis' => [$adv->id => null]]);
        $doc = app(CasoService::class)->enviarDocumento($adv, $caso, UploadedFile::fake()->createWithContent('rg.pdf', "%PDF-1.4\nrg"), ['categoria' => 'documento_pessoal']);

        $this->assertStringStartsWith("juridico/casos/{$caso->id}/", $doc->arquivo);
        Storage::disk('documentos')->assertExists($doc->arquivo);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->actingAs($adv)->get(route('juridico.documentos.baixar', $doc))->assertOk();
        $this->assertTrue(Auditoria::where('evento', 'baixou')->exists());
    }

    public function test_equipe_juridica_entra_no_painel_e_outros_perfis_nao(): void
    {
        $sec = $this->usuario('secretaria_juridica');
        $this->actingAs($sec)->get(route('dashboard'))->assertRedirect(route('juridico.painel'));
        $this->actingAs($sec)->get(route('juridico.painel'))->assertOk()->assertSee('Jurídico');

        $mod = $this->usuario('moderador');
        $this->actingAs($mod)->get(route('juridico.painel'))->assertRedirect(route('index'));
        $this->actingAs($mod)->get(route('juridico.casos.index'))->assertRedirect(route('index'));

        $socio = $this->usuario('associado');
        $this->actingAs($socio)->get(route('juridico.casos.index'))->assertRedirect(route('index'));
    }

    public function test_responsavel_precisa_ser_da_equipe(): void
    {
        $adv = $this->usuario('advogado', ['oab' => '1']);
        $mod = $this->usuario('moderador');
        $caso = $this->caso($adv, ['sigiloso' => true, 'responsaveis' => [$adv->id => null, $mod->id => null]]);

        $this->assertFalse($caso->responsaveis()->whereKey($mod->id)->exists());
        $this->assertTrue($caso->responsaveis()->whereKey($adv->id)->exists());
    }

    public function test_triagem_vencida_nao_aceita_resposta(): void
    {
        $adv = $this->usuario('advogado', ['oab' => '1']);
        $a = $this->associado();
        $caso = app(CasoService::class)->abrir($adv, ['tipo_id' => $this->tipo('consultiva')->id, 'titulo' => 'Consulta', 'associados' => [$a->id], 'responsaveis' => [$adv->id => null]]);
        $r = app(CasoService::class)->criarTriagem($adv, $caso, $a, 1);

        $this->post(route('juridico.triagem.confirmar', $r['token']), ['cpf' => '11122233344'])->assertRedirect();
        $this->travel(2)->days();
        $this->post(route('juridico.triagem.responder', $r['token']), ['respostas' => ['Dúvida'], 'aceite' => 1])->assertSessionHas('error');
        $this->assertSame('pendente', $r['triagem']->fresh()->status);
    }

    public function test_peca_mostra_associado_desfiliado(): void
    {
        $adv = $this->usuario('advogado', ['oab' => '1']);
        $a = $this->associado();
        $a->forceFill(['desfiliado_em' => '2026-11-30'])->save();
        $caso = $this->caso($adv, ['associados' => [$a->id]]);

        $valores = app(GeradorPeca::class)->valores($caso, $a->fresh(), $adv, now());
        $this->assertSame('Desfiliado em 30/11/2026', $valores['associado.situacao']);
        $this->actingAs($adv)->get(route('juridico.casos.show', $caso))->assertSee('Desfiliado');
    }

    public function test_presidente_guarda_a_oab_da_equipe(): void
    {
        $pres = $this->usuario('presidente');
        $adv = $this->usuario('advogado');
        $this->actingAs($pres)->put(route('juridico.equipe.update', $adv), ['oab' => ''])->assertSessionHasErrors('oab');
        $this->actingAs($pres)->put(route('juridico.equipe.update', $adv), ['oab' => '18.314', 'oab_uf' => 'rn'])->assertSessionHas('success');
        $this->assertSame('OAB/RN 18.314', $adv->fresh()->oabFormatada());

        $mod = $this->usuario('moderador');
        $this->actingAs($pres)->put(route('juridico.equipe.update', $mod), ['oab' => '1'])->assertNotFound();
        $this->actingAs($adv)->get(route('juridico.equipe.index'))->assertRedirect(route('index'));
    }
}
