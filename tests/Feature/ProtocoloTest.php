<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\ProtocoloDocumento;
use App\Models\ProtocoloProcesso;
use App\Models\ProtocoloTipo;
use App\Models\ProtocoloUnidade;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use App\Jobs\EnviarAvisoProtocolo;
use App\Models\ProtocoloNotificacao;
use App\Services\Protocolo\ProtocoloService;
use Tests\TestCase;

class ProtocoloTest extends TestCase
{
    use RefreshDatabase;

    private User $atendente;   // setor PROTOCOLO
    private User $advogado;    // setor JUR
    private User $tesoureiro;  // setor FIN
    private User $socio;       // usuário do associado
    private Associado $associado;
    private ProtocoloUnidade $protocolo;
    private ProtocoloUnidade $jur;
    private ProtocoloUnidade $fin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('documentos');
        Storage::fake('local'); // para provar que nada vai para o disco do container

        $this->protocolo = ProtocoloUnidade::where('sigla', 'PROTOCOLO')->firstOrFail();
        $this->jur = ProtocoloUnidade::where('sigla', 'JUR')->firstOrFail();
        $this->fin = ProtocoloUnidade::where('sigla', 'FIN')->firstOrFail();

        $this->atendente = $this->membro('Atendente', 'moderador', $this->protocolo);
        $this->advogado = $this->membro('Advogado', 'moderador', $this->jur);
        $this->tesoureiro = $this->membro('Tesoureiro', 'financeiro', $this->fin);

        $this->associado = Associado::forceCreate(['nome' => 'Soldado Fulano', 'cpf' => '12345678901']);
        $this->socio = User::factory()->create(['name' => 'Soldado Fulano', 'associado_id' => $this->associado->id, 'password' => 'senha-socio']);
        $this->socio->assignRole('associado');
    }

    private function membro(string $nome, string $perfil, ProtocoloUnidade $unidade): User
    {
        $u = User::factory()->create(['name' => $nome, 'password' => 'senha-' . strtolower($nome)]);
        $u->assignRole($perfil);
        $unidade->usuarios()->attach($u->id);

        return $u;
    }

    private function pdf(string $nome = 'doc.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nome, "%PDF-1.4\n% " . uniqid() . "\n%%EOF");
    }

    private function abrir(string $nivel = 'restrito', array $extra = []): ProtocoloProcesso
    {
        $tipo = ProtocoloTipo::where('nome', 'Comunicação interna')->firstOrFail();
        $this->actingAs($this->atendente)->post('/protocolo', [
            'tipo_id' => $tipo->id, 'assunto' => 'Compra de material', 'nivel_acesso' => $nivel,
        ] + $extra)->assertRedirect();

        return ProtocoloProcesso::latest('id')->firstOrFail();
    }

    public function test_abertura_numera_por_ano_e_registra_o_andamento(): void
    {
        $p1 = $this->abrir();
        $p2 = $this->abrir(extra: ['cpf_interessado' => '123.456.789-01']);

        $ano = now()->year;
        $this->assertSame("000001/{$ano}", $p1->numero);
        $this->assertSame("000002/{$ano}", $p2->numero);
        $this->assertSame($this->associado->id, $p2->interessado_associado_id);
        $this->assertTrue($p1->abertoEm()->whereKey($this->protocolo->id)->exists());
        $this->assertSame('abertura', $p1->andamentos()->first()->tipo);

        // CPF que não é de associado
        $this->actingAs($this->atendente)->post('/protocolo', ['tipo_id' => $p1->tipo_id, 'assunto' => 'x', 'nivel_acesso' => 'publico', 'cpf_interessado' => '999'])
            ->assertSessionHas('error');

        // Quem não tem setor não abre
        $semSetor = User::factory()->create();
        $semSetor->assignRole('moderador');
        $this->actingAs($semSetor)->get('/protocolo')->assertForbidden();
    }

    public function test_comando_apaga_processos_de_teste_e_numeracao_recomeca(): void
    {
        $p1 = $this->abrir();
        $p2 = $this->abrir();
        $ano = now()->year;
        $this->artisan('aspra:apagar-processos-de-teste', ['numeros' => ["000009/{$ano}"], '--forcar' => true])->assertSuccessful();
        $this->assertSame(2, ProtocoloProcesso::count()); // número que não existe: nada apagado
        $this->artisan('aspra:apagar-processos-de-teste', ['numeros' => [$p1->numero, $p2->numero]])
            ->expectsConfirmation('Apagar DEFINITIVAMENTE estes 2 processo(s), com documentos e arquivos? Não há como desfazer.', 'yes')
            ->assertSuccessful();
        $this->assertSame(0, ProtocoloProcesso::count());
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('protocolo_andamentos')->count());
        $this->assertSame("000001/{$ano}", $this->abrir()->numero);
    }

    public function test_comando_limpa_a_auditoria_dos_testes(): void
    {
        $this->abrir(); // gera auditoria
        app(\App\Services\AuditoriaService::class)->registrar('login', [], $this->atendente);
        $this->assertGreaterThan(0, \App\Models\Auditoria::count());
        $this->artisan('aspra:limpar-auditoria-de-teste')
            ->expectsConfirmation('Apagar DEFINITIVAMENTE esses registros de teste? Não há como desfazer.', 'yes')->assertSuccessful();
        $this->assertSame(1, \App\Models\Auditoria::count());
        $this->assertSame('auditoria_iniciada', \App\Models\Auditoria::first()->evento);
        $this->expectException(\LogicException::class);
        \App\Models\Auditoria::first()->delete(); // pelo sistema continua proibido apagar
    }

    public function test_documento_interno_rascunho_assinatura_e_cancelamento(): void
    {
        $p = $this->abrir();

        $this->actingAs($this->atendente)->post("/protocolo/processos/{$p->id}/documentos", [
            'especie' => 'despacho', 'titulo' => 'Despacho inicial', 'conteudo' => "Encaminhe-se.\nNatal, data.", 'visivel_interessado' => '1',
        ])->assertRedirect();
        $doc = ProtocoloDocumento::firstOrFail();
        $this->assertTrue($doc->rascunho());

        $this->actingAs($this->atendente)->put("/protocolo/documentos/{$doc->id}", ['titulo' => 'Despacho', 'conteudo' => 'Encaminhe-se à tesouraria.'])
            ->assertSessionHas('success');

        // Senha errada não assina
        $this->actingAs($this->atendente)->post("/protocolo/documentos/{$doc->id}/assinar", ['senha' => 'errada'])->assertSessionHas('error');

        $this->actingAs($this->atendente)->post("/protocolo/documentos/{$doc->id}/assinar", ['senha' => 'senha-atendente', 'cargo' => 'Secretária'])
            ->assertSessionHas('success');
        $doc->refresh();
        $this->assertSame('assinado', $doc->status);
        $this->assertSame(hash('sha256', 'Encaminhe-se à tesouraria.'), $doc->hash);
        $codigo = $doc->assinaturas()->first()->codigo;

        // Assinado não se edita nem se exclui
        $this->actingAs($this->atendente)->put("/protocolo/documentos/{$doc->id}", ['titulo' => 'x', 'conteudo' => 'mudado'])->assertSessionHas('error');
        $this->actingAs($this->atendente)->delete("/protocolo/documentos/{$doc->id}")->assertSessionHas('error');
        $this->assertSame('Encaminhe-se à tesouraria.', $doc->fresh()->conteudo);

        // Conferência pública
        $this->get("/verificar-documento/{$codigo}")->assertOk()->assertSee('válida')->assertSee($p->numero)->assertDontSee('tesouraria');
        $this->get('/verificar-documento/NAO-EXISTE')->assertOk()->assertSee('Nenhum documento');

        // Impressão com o código
        $this->actingAs($this->atendente)->get("/protocolo/documentos/{$doc->id}/imprimir")->assertOk()->assertSee($codigo);

        // Cancelar exige motivo e mantém o documento no processo
        $this->actingAs($this->atendente)->post("/protocolo/documentos/{$doc->id}/cancelar", ['motivo' => 'Valor errado no despacho'])->assertSessionHas('success');
        $this->assertSame('cancelado', $doc->fresh()->status);
        $this->get("/verificar-documento/{$codigo}")->assertSee('cancelado');

        // Rascunho sem assinatura pode ser excluído
        $this->actingAs($this->atendente)->post("/protocolo/processos/{$p->id}/documentos", ['especie' => 'memorando', 'titulo' => 'M', 'conteudo' => 'Texto']);
        $rasc = ProtocoloDocumento::latest('id')->first();
        $this->actingAs($this->atendente)->delete("/protocolo/documentos/{$rasc->id}")->assertRedirect();
        $this->assertModelMissing($rasc);
    }

    public function test_tramitacao_entre_setores(): void
    {
        $p = $this->abrir();

        // Jurídico ainda não vê o processo restrito
        $this->actingAs($this->advogado)->get("/protocolo/processos/{$p->id}")->assertForbidden();

        $this->actingAs($this->atendente)->post("/protocolo/processos/{$p->id}/enviar", [
            'destinos' => [$this->jur->id], 'despacho' => 'Para parecer', 'prazo_dias' => 5,
        ])->assertRedirect(route('protocolo.index'));

        $this->assertFalse($p->abertoEm()->whereKey($this->protocolo->id)->exists());
        $pivot = $p->abertoEm()->whereKey($this->jur->id)->first()->pivot;
        $this->assertNull($pivot->recebido_em);
        $this->assertSame(now()->addDays(5)->toDateString(), \Carbon\Carbon::parse($pivot->prazo)->toDateString());

        // Na caixa do jurídico aparece como novo
        $this->actingAs($this->advogado)->get('/protocolo')->assertOk()->assertSee($p->numero)->assertSee('novo');
        $this->actingAs($this->advogado)->post("/protocolo/processos/{$p->id}/receber")->assertSessionHas('success');
        $this->assertNotNull($p->abertoEm()->whereKey($this->jur->id)->first()->pivot->recebido_em);

        // O atendimento não age mais (o processo saiu de lá), mas ainda consulta (já passou por lá)
        $this->actingAs($this->atendente)->get("/protocolo/processos/{$p->id}")->assertOk()->assertSee('Reabrir no meu setor');
        $this->actingAs($this->atendente)->post("/protocolo/processos/{$p->id}/documentos", ['especie' => 'despacho', 'titulo' => 'x', 'conteudo' => 'y'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'não está aberto'));

        // Jurídico envia à tesouraria mantendo aberto consigo
        $this->actingAs($this->advogado)->post("/protocolo/processos/{$p->id}/enviar", ['destinos' => [$this->fin->id], 'manter_aberto' => '1'])->assertSessionHas('success');
        $this->assertEqualsCanonicalizing([$this->jur->id, $this->fin->id], $p->abertoEm()->pluck('protocolo_unidades.id')->all());

        // Concluir nos dois setores conclui o processo
        $this->actingAs($this->tesoureiro)->post("/protocolo/processos/{$p->id}/concluir")->assertRedirect();
        $this->assertSame('aberto', $p->fresh()->status);
        $this->actingAs($this->advogado)->post("/protocolo/processos/{$p->id}/concluir", ['observacao' => 'Parecer favorável'])->assertRedirect();
        $this->assertSame('concluido', $p->fresh()->status);

        // Reabertura por setor por onde passou, com motivo
        $this->actingAs($this->atendente)->post("/protocolo/processos/{$p->id}/reabrir", ['motivo' => 'Faltou anexar a nota'])->assertSessionHas('success');
        $this->assertSame('aberto', $p->fresh()->status);

        // Histórico completo
        $tipos = $p->andamentos()->pluck('tipo')->all();
        foreach (['abertura', 'envio', 'recebimento', 'conclusao_unidade', 'reabertura'] as $t) {
            $this->assertContains($t, $tipos);
        }
    }

    public function test_niveis_de_acesso(): void
    {
        $publico = $this->abrir('publico');
        $restrito = $this->abrir('restrito');
        $sigiloso = $this->abrir('sigiloso');

        // Níveis de acesso (25/12/2026): cada setor vê só os seus, mesmo o processo público
        $this->actingAs($this->advogado)->get("/protocolo/processos/{$publico->id}")->assertForbidden();
        $this->actingAs($this->advogado)->get("/protocolo/processos/{$restrito->id}")->assertForbidden();
        $this->actingAs($this->advogado)->get("/protocolo/processos/{$sigiloso->id}")->assertForbidden();

        // Pesquisa só traz o que a pessoa pode ver
        $this->actingAs($this->advogado)->get('/protocolo?q=Compra')->assertOk()
            ->assertDontSee($publico->numero)->assertDontSee($restrito->numero)->assertDontSee($sigiloso->numero);

        // A Presidência vê tudo, inclusive o sigiloso (decisão do presidente)
        $pres = User::factory()->create();
        $pres->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $pres->assignRole('presidente');
        $this->actingAs($pres)->get("/protocolo/processos/{$restrito->id}")->assertOk();
        $this->actingAs($pres)->get("/protocolo/processos/{$sigiloso->id}")->assertOk();
        $this->actingAs($pres)->get('/protocolo?q=Compra')->assertSee($sigiloso->numero);

        // O admin técnico não vê documentos de setor (níveis de acesso, 25/12/2026); sigiloso só com credencial
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->get("/protocolo/processos/{$restrito->id}")->assertForbidden();
        $this->actingAs($admin)->get("/protocolo/processos/{$sigiloso->id}")->assertForbidden();
        $this->actingAs($this->atendente)->post("/protocolo/processos/{$sigiloso->id}/credenciar", ['user_id' => $admin->id])->assertSessionHas('success');
        $this->actingAs($admin)->get("/protocolo/processos/{$sigiloso->id}")->assertOk();

        // Enviado ao jurídico, o sigiloso fica visível para quem está no setor enquanto estiver aberto lá
        $this->actingAs($this->atendente)->post("/protocolo/processos/{$sigiloso->id}/enviar", ['destinos' => [$this->jur->id]]);
        $this->actingAs($this->advogado)->get("/protocolo/processos/{$sigiloso->id}")->assertOk();
    }

    public function test_associado_protocola_acompanha_e_responde_diligencia(): void
    {
        $tipo = ProtocoloTipo::where('nome', 'Pedido de assistência jurídica')->firstOrFail();

        // Senha errada
        $this->actingAs($this->socio)->post('/meus-protocolos', ['tipo_id' => $tipo->id, 'assunto' => 'Promoção', 'texto' => 'Peço assistência na minha promoção.', 'senha' => 'x'])
            ->assertSessionHas('error');

        $this->actingAs($this->socio)->post('/meus-protocolos', [
            'tipo_id' => $tipo->id, 'assunto' => 'Promoção atrasada', 'texto' => 'Peço assistência na minha promoção.',
            'anexos' => [$this->pdf('ficha.pdf')], 'senha' => 'senha-socio',
        ])->assertRedirect();

        $p = ProtocoloProcesso::firstOrFail();
        $this->assertTrue($p->aberto_pelo_associado);
        $this->assertSame('sigiloso', $p->nivel_acesso);
        $this->assertTrue($p->abertoEm()->whereKey($this->jur->id)->exists()); // setor inicial do tipo
        $this->assertSame(2, $p->documentos()->count()); // requerimento assinado + anexo
        $this->assertTrue($p->documentos()->where('especie', 'externo')->first()->enviado_pelo_interessado);

        // Jurídico vê (aberto lá); atendimento não
        $this->actingAs($this->advogado)->get("/protocolo/processos/{$p->id}")->assertOk()->assertSee('Promoção atrasada');
        $this->actingAs($this->atendente)->get("/protocolo/processos/{$p->id}")->assertForbidden();

        // Documento interno não liberado não aparece para o associado
        $this->actingAs($this->advogado)->post("/protocolo/processos/{$p->id}/documentos", ['especie' => 'parecer', 'titulo' => 'Parecer interno', 'conteudo' => 'Análise reservada']);
        $parecer = ProtocoloDocumento::where('titulo', 'Parecer interno')->first();
        $this->actingAs($this->advogado)->post("/protocolo/documentos/{$parecer->id}/assinar", ['senha' => 'senha-advogado']);

        // Diligência
        $this->actingAs($this->advogado)->post("/protocolo/processos/{$p->id}/diligencia", ['pedido' => 'Envie a ficha de avaliação de 2025', 'prazo_dias' => 10])
            ->assertSessionHas('success');

        $this->actingAs($this->socio)->get('/meus-protocolos')->assertOk()->assertSee($p->numero)->assertSee('a ASPRA pediu algo a você');
        $this->actingAs($this->socio)->get("/meus-protocolos/{$p->id}")->assertOk()
            ->assertSee('Envie a ficha de avaliação de 2025')->assertDontSee('Parecer interno');
        $this->actingAs($this->socio)->get("/meus-protocolos/documentos/{$parecer->id}")->assertForbidden();

        $this->actingAs($this->socio)->post("/meus-protocolos/{$p->id}/responder", ['texto' => 'Segue a ficha.', 'anexos' => [$this->pdf('ficha2025.pdf')], 'senha' => 'senha-socio'])
            ->assertSessionHas('success');
        $p->refresh();
        $this->assertFalse($p->aguardando_interessado);
        $this->assertNull($p->abertoEm()->whereKey($this->jur->id)->first()->pivot->recebido_em); // volta a chamar atenção na caixa

        // Outro associado não vê
        $outro = User::factory()->create(['associado_id' => Associado::forceCreate(['nome' => 'Outro', 'cpf' => '22222222222'])->id]);
        $outro->assignRole('associado');
        $this->actingAs($outro)->get("/meus-protocolos/{$p->id}")->assertForbidden();

        // Associado não entra na área da equipe
        $this->assertContains($this->actingAs($this->socio)->get('/protocolo')->status(), [302, 403]);
    }

    public function test_juntar_externo_aceita_so_pdf_e_imagem(): void
    {
        $p = $this->abrir();

        $this->actingAs($this->atendente)->post("/protocolo/processos/{$p->id}/juntar", [
            'titulo' => 'Planilha', 'arquivo' => UploadedFile::fake()->createWithContent('x.pdf', 'texto qualquer'),
        ])->assertSessionHas('error', fn ($m) => str_contains($m, 'PDF, JPG ou PNG'));

        $this->actingAs($this->atendente)->post("/protocolo/processos/{$p->id}/juntar", ['titulo' => 'Ofício da PM', 'arquivo' => $this->pdf('oficio.pdf')])
            ->assertSessionHas('success');

        $doc = ProtocoloDocumento::firstOrFail();
        $this->assertSame('juntado', $doc->status);
        // No SeaweedFS (bucket documentos), nunca no disco local, que se perde no deploy
        Storage::disk('documentos')->assertExists($doc->arquivo);
        Storage::disk('local')->assertMissing($doc->arquivo);
        $this->actingAs($this->atendente)->get("/protocolo/documentos/{$doc->id}/arquivo")->assertOk();

        // Mais de 10 MB (limite do PHP do container) é recusado com mensagem em português
        $this->actingAs($this->atendente)->post("/protocolo/processos/{$p->id}/juntar", [
            'titulo' => 'Grande', 'arquivo' => UploadedFile::fake()->create('grande.pdf', 10241, 'application/pdf'),
        ])->assertSessionHasErrors(['arquivo' => 'O arquivo pode ter no máximo 10 MB.']);
    }

    public function test_interessado_e_achado_mesmo_com_cpf_gravado_com_mascara(): void
    {
        $mascarado = Associado::forceCreate(['nome' => 'Cabo Mascarado', 'cpf' => '042.811.530-07']);

        $p = $this->abrir(extra: ['cpf_interessado' => '04281153007']);
        $this->assertSame($mascarado->id, $p->interessado_associado_id);

        // Pesquisa pelo CPF, digitado com ou sem máscara
        foreach (['04281153007', '042.811.530-07'] as $busca) {
            $this->actingAs($this->atendente)->get('/protocolo?aba=pesquisa&q=' . urlencode($busca))
                ->assertOk()->assertSee($p->numero);
        }
    }

    public function test_quadro_pessoas_por_setores(): void
    {
        $admin = User::factory()->create(['name' => 'Admin do Quadro']);
        $admin->assignRole('admin');
        $semPerfil = User::factory()->create(['name' => 'Conta Antiga Sem Perfil']);

        // Mostra só a equipe (o associado e quem não tem perfil ficam de fora)
        $this->actingAs($admin)->get('/protocolo/configurar')->assertOk()
            ->assertSee('Pessoas × Setores')->assertSee('Atendente')->assertSee('Admin do Quadro')
            ->assertDontSee('Conta Antiga Sem Perfil')->assertDontSee('Soldado Fulano');

        // Atendente: sai do PROTOCOLO e entra no JUR e no FIN; admin entra no FIN; os outros ficam como estão
        $this->actingAs($admin)->put('/protocolo/configurar/membros', [
            'pessoas' => [$this->atendente->id, $admin->id, $this->advogado->id, $this->tesoureiro->id, $semPerfil->id, $this->socio->id],
            'membros' => [
                $this->atendente->id => [$this->jur->id, $this->fin->id],
                $admin->id => [$this->fin->id],
                $this->advogado->id => [$this->jur->id],
                $this->tesoureiro->id => [$this->fin->id],
                $semPerfil->id => [$this->jur->id], // fora da equipe: ignorado
                $this->socio->id => [$this->jur->id], // associado: ignorado
            ],
        ])->assertSessionHas('success', fn ($m) => str_contains($m, '4 alteração'));

        $this->assertEqualsCanonicalizing([$this->jur->id, $this->fin->id], $this->atendente->unidadesProtocolo()->pluck('protocolo_unidades.id')->all());
        $this->assertEqualsCanonicalizing([$this->fin->id], $admin->unidadesProtocolo()->pluck('protocolo_unidades.id')->all());
        $this->assertFalse($semPerfil->unidadesProtocolo()->exists());
        $this->assertFalse($this->socio->unidadesProtocolo()->exists());

        // Cada entrada e saída vai para a auditoria
        $this->assertSame(3, \App\Models\Auditoria::where('evento', 'setor_incluido')->count());
        $this->assertTrue(\App\Models\Auditoria::where('evento', 'setor_removido')->where('recurso_id', $this->atendente->id)
            ->where('recurso_descricao', 'like', '%PROTOCOLO%')->exists());

        // Sem mudança: avisa e não registra nada
        $this->actingAs($admin)->put('/protocolo/configurar/membros', ['pessoas' => [$admin->id], 'membros' => [$admin->id => [$this->fin->id]]])
            ->assertSessionHas('success', 'Nenhuma alteração nos setores.');

        // Moderador não mexe no quadro
        $this->assertContains($this->actingAs($this->atendente)->put('/protocolo/configurar/membros', ['pessoas' => [$this->atendente->id]])->status(), [302, 403]);
        $this->assertTrue($this->atendente->unidadesProtocolo()->whereKey($this->jur->id)->exists());
    }

    public function test_sobrestar_bloqueia_envio_ate_retomar(): void
    {
        $p = $this->abrir();
        $this->actingAs($this->atendente)->post("/protocolo/processos/{$p->id}/sobrestar", ['motivo' => 'Aguardando assembleia'])->assertSessionHas('success');
        $this->actingAs($this->atendente)->post("/protocolo/processos/{$p->id}/enviar", ['destinos' => [$this->jur->id]])->assertSessionHas('error', fn ($m) => str_contains($m, 'sobrestado'));
        $this->actingAs($this->atendente)->post("/protocolo/processos/{$p->id}/retomar")->assertSessionHas('success');
        $this->actingAs($this->atendente)->post("/protocolo/processos/{$p->id}/enviar", ['destinos' => [$this->jur->id]])->assertRedirect(route('protocolo.index'));
    }

    public function test_configuracao_de_setores_e_tipos(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->get('/protocolo/configurar')->assertOk()->assertSee('PROTOCOLO')->assertSee('REG-CAICO');
        $this->actingAs($admin)->post('/protocolo/configurar/setores', ['sigla' => 'com', 'nome' => 'Comunicação'])
            ->assertSessionHas('success');
        $this->assertNotNull(ProtocoloUnidade::where('sigla', 'COM')->first());

        // Salvar o cartão do setor não mexe nos membros
        $this->actingAs($admin)->put("/protocolo/configurar/setores/{$this->jur->id}", ['sigla' => 'JUR', 'nome' => 'Jurídico', 'ativa' => '1'])
            ->assertSessionHas('success');
        $this->assertTrue($this->jur->usuarios()->whereKey($this->advogado->id)->exists());

        // Setor com processo aberto não se desativa
        $this->abrir();
        $this->actingAs($admin)->put("/protocolo/configurar/setores/{$this->protocolo->id}", ['sigla' => 'PROTOCOLO', 'nome' => 'Atendimento', 'ativa' => '0'])
            ->assertSessionHas('error');

        $this->actingAs($admin)->post('/protocolo/configurar/tipos', ['nome' => 'Pedido de carteirinha', 'nivel_acesso_padrao' => 'restrito', 'associado_pode_abrir' => '1'])
            ->assertSessionHas('success');
        $this->actingAs($this->socio)->get('/meus-protocolos/novo')->assertOk()->assertSee('Pedido de carteirinha');

        // Moderador não configura
        $this->assertContains($this->actingAs($this->atendente)->get('/protocolo/configurar')->status(), [302, 403]);
    }

    public function test_quem_esta_em_dois_setores_age_no_setor_onde_o_processo_esta(): void
    {
        // O presidente acumula Presidência e Conselho Deliberativo
        $pres = User::factory()->create(['password' => 'senha-pres']);
        $pres->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $pres->assignRole('presidente');
        $cd = ProtocoloUnidade::where('sigla', 'CD')->first();
        $presidencia = ProtocoloUnidade::where('sigla', 'PRES')->first();
        $cd->usuarios()->attach($pres->id);
        $presidencia->usuarios()->attach($pres->id);

        $p = $this->abrir();
        $this->actingAs($this->atendente)->post("/protocolo/processos/{$p->id}/enviar", ['destinos' => [$presidencia->id]]);

        // A caixa abre no setor que tem processo novo
        $this->actingAs($pres)->get('/protocolo')->assertOk()->assertSee($p->numero);

        // Mesmo com o CD escolhido na caixa, no processo ele age pela Presidência
        $this->actingAs($pres)->withSession(['protocolo_unidade_id' => $cd->id])
            ->get("/protocolo/processos/{$p->id}")->assertOk()->assertSee('Ações do setor PRES');
        $this->actingAs($pres)->withSession(['protocolo_unidade_id' => $cd->id])
            ->post("/protocolo/processos/{$p->id}/concluir")->assertRedirect(route('protocolo.index'));
        $this->assertSame('concluido', $p->fresh()->status);
    }

    public function test_avisos_por_whatsapp_ao_interessado(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        config(['app.url' => 'https://asprarn.com.br']);
        $this->travelTo(now()->setTime(10, 0)); // dentro do horário de envio
        \App\Models\Contato::forceCreate(['associado_id' => $this->associado->id, 'tel_celular' => '84988887777']);

        $tipo = ProtocoloTipo::where('nome', 'Requerimento do associado')->firstOrFail();
        $this->actingAs($this->socio)->post('/meus-protocolos', ['tipo_id' => $tipo->id, 'assunto' => 'Segunda via da carteirinha',
            'texto' => 'Peço a segunda via da minha carteirinha.', 'senha' => 'senha-socio']);
        $p = ProtocoloProcesso::firstOrFail();

        // Confirmação do protocolo: vai para a fila, com espera de 2 minutos
        $aviso = ProtocoloNotificacao::firstOrFail();
        $this->assertSame('84988887777', $aviso->telefone);
        $this->assertStringContainsString("Protocolo nº {$p->numero}", $aviso->mensagem);
        \Illuminate\Support\Facades\Queue::assertPushed(EnviarAvisoProtocolo::class, fn ($job) => $job->notificacaoId === $aviso->id
            && $job->delay->equalTo(now()->addMinutes(2)));
        $aviso->forceFill(['entregue_ao_n8n_em' => now()])->save(); // como se o envio já tivesse saído

        // Pedido ao interessado: aviso sem o conteúdo do pedido
        $this->actingAs($this->atendente)->post("/protocolo/processos/{$p->id}/receber");
        $this->actingAs($this->atendente)->post("/protocolo/processos/{$p->id}/diligencia", ['pedido' => 'Envie o boletim de ocorrência', 'prazo_dias' => 5]);
        // Andamento interno (não visível) não gera aviso
        $this->actingAs($this->atendente)->post("/protocolo/processos/{$p->id}/enviar", ['destinos' => [$this->fin->id], 'manter_aberto' => '1']);

        $pendentes = ProtocoloNotificacao::whereNull('entregue_ao_n8n_em')->get();
        $this->assertCount(1, $pendentes);
        $this->assertStringContainsString('precisamos de uma informação', $pendentes[0]->mensagem);
        $this->assertStringNotContainsString('boletim', $pendentes[0]->mensagem);
        $this->assertStringContainsString('https://asprarn.com.br/meus-protocolos', $pendentes[0]->mensagem);
        $pendentes[0]->forceFill(['entregue_ao_n8n_em' => now()])->save();

        // A resposta do próprio associado não gera aviso para ele
        $this->actingAs($this->socio)->post("/meus-protocolos/{$p->id}/responder", ['texto' => 'Segue.', 'senha' => 'senha-socio']);
        $this->assertSame(0, ProtocoloNotificacao::whereNull('entregue_ao_n8n_em')->count());
    }

    public function test_aviso_nao_sai_de_madrugada(): void
    {
        $servico = app(ProtocoloService::class);

        $this->travelTo(now()->setTime(10, 0));
        $this->assertTrue($servico->quandoAvisar()->equalTo(now()->addMinutes(2)));

        $this->travelTo(now()->setTime(20, 59)); // 2 min depois já passa das 21h: fica para as 8h do dia seguinte
        $this->assertSame(now()->addDay()->setTime(8, 0)->toDateTimeString(), $servico->quandoAvisar()->toDateTimeString());

        $this->travelTo(now()->setTime(3, 0)); // madrugada: às 8h do mesmo dia
        $this->assertSame(now()->setTime(8, 0)->toDateTimeString(), $servico->quandoAvisar()->toDateTimeString());
    }

    public function test_envio_do_aviso_ao_webhook_do_n8n(): void
    {
        config(['services.n8n.token' => 'token-n8n', 'services.n8n.webhook_protocolo' => 'https://n8n.teste/webhook/protocolo']);
        $p = $this->abrir();
        $aviso = ProtocoloNotificacao::forceCreate(['processo_id' => $p->id, 'associado_id' => $this->associado->id,
            'telefone' => '84988887777', 'mensagem' => 'ASPRA PM/RN: há novidade no seu protocolo.']);

        // 1ª chamada: n8n fora do ar; 2ª: responde
        \Illuminate\Support\Facades\Http::fake(['n8n.teste/*' => \Illuminate\Support\Facades\Http::sequence()
            ->push('erro', 500)->push(['ok' => true])]);

        // n8n fora do ar: erro (a fila tenta de novo) e o aviso continua pendente
        try {
            (new EnviarAvisoProtocolo($aviso->id))->handle();
            $this->fail('Deveria lançar exceção para a fila tentar de novo');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('HTTP 500', $e->getMessage());
        }
        $this->assertNull($aviso->fresh()->entregue_ao_n8n_em);

        // n8n respondeu: marca como entregue, com a chave no cabeçalho
        (new EnviarAvisoProtocolo($aviso->id))->handle();
        $this->assertNotNull($aviso->fresh()->entregue_ao_n8n_em);
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r->url() === 'https://n8n.teste/webhook/protocolo'
            && $r->hasHeader('x-api-key', 'token-n8n') && $r['numero'] === '84988887777' && $r['instancia'] === 'AspraAdm');

        // Já entregue: não envia de novo (continuam só as 2 chamadas acima)
        (new EnviarAvisoProtocolo($aviso->id))->handle();
        \Illuminate\Support\Facades\Http::assertSentCount(2);
    }

    public function test_caixa_todos_os_meus_setores_e_presidencia_ve_todos_os_setores(): void
    {
        // Pedido de assistência jurídica do associado vai para o JUR (sigiloso); comunicação interna fica no PROTOCOLO
        $tipo = ProtocoloTipo::where('nome', 'Pedido de assistência jurídica')->firstOrFail();
        $this->actingAs($this->socio)->post('/meus-protocolos', ['tipo_id' => $tipo->id, 'assunto' => 'Prisão em serviço', 'texto' => 'Preciso de advogado.', 'senha' => 'senha-socio'])->assertRedirect();
        $pedido = ProtocoloProcesso::firstOrFail();
        $interno = $this->abrir();

        // Quem está em dois setores vê os dois na caixa "Todos os meus setores", com a coluna do setor
        $this->jur->usuarios()->attach($this->atendente->id);
        $this->actingAs($this->atendente)->post('/protocolo/setor', ['unidade_id' => 'meus'])->assertRedirect();
        $this->actingAs($this->atendente)->get('/protocolo')->assertOk()
            ->assertSee($pedido->numero)->assertSee($interno->numero)->assertSee('pedido do associado')->assertSee('Todos os meus setores');
        // Quem não é da Presidência não escolhe "todos os setores"
        $this->actingAs($this->atendente)->post('/protocolo/setor', ['unidade_id' => 'todos'])->assertForbidden();

        // Presidente sem setor nenhum: entra direto em "todos os setores" e vê até o sigiloso
        $pres = User::factory()->create(['name' => 'Presidente']);
        $pres->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $pres->assignRole('presidente');
        $this->actingAs($pres)->get('/protocolo')->assertOk()
            ->assertSee('Todos os setores (Presidência – supervisão)')->assertSee($pedido->numero)->assertSee($interno->numero)->assertSee('JUR');
        $this->actingAs($pres)->get(route('protocolo.show', $pedido))->assertOk();
    }
}
