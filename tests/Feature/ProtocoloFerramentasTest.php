<?php

namespace Tests\Feature;

use App\Jobs\EnviarComunicadoAssociado;
use App\Models\Associado;
use App\Models\ProtocoloDocumento;
use App\Models\ProtocoloProcesso;
use App\Models\ProtocoloPublicacao;
use App\Models\ProtocoloPublicacaoDestinatario;
use App\Models\ProtocoloTipo;
use App\Models\ProtocoloTipoDocumento;
use App\Models\ProtocoloUnidade;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Ferramentas do Protocolo no estilo do SEI (25/12/2026) */
class ProtocoloFerramentasTest extends TestCase
{
    use RefreshDatabase;

    private User $atendente;
    private User $advogado;
    private User $presidente;
    private ProtocoloUnidade $protocolo;
    private ProtocoloUnidade $jur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('documentos');
        Queue::fake();

        $this->protocolo = ProtocoloUnidade::where('sigla', 'PROTOCOLO')->firstOrFail();
        $this->jur = ProtocoloUnidade::where('sigla', 'JUR')->firstOrFail();
        $this->atendente = $this->membro('Atendente', 'moderador', $this->protocolo);
        $this->advogado = $this->membro('Advogado', 'moderador', $this->jur);
        $this->presidente = $this->membro('Presidente', 'presidente', ProtocoloUnidade::where('sigla', 'PRES')->firstOrFail());
    }

    private function membro(string $nome, string $perfil, ProtocoloUnidade $u): User
    {
        $user = User::factory()->create(['name' => $nome, 'password' => 'senha-' . strtolower($nome)]);
        $user->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $user->assignRole($perfil);
        $u->usuarios()->attach($user->id);

        return $user;
    }

    private function abrir(User $quem, string $assunto = 'Assembleia de 2027'): ProtocoloProcesso
    {
        $tipo = ProtocoloTipo::where('nome', 'Comunicação interna')->firstOrFail();
        $this->actingAs($quem)->post('/protocolo', ['tipo_id' => $tipo->id, 'assunto' => $assunto, 'nivel_acesso' => 'restrito'])->assertRedirect();

        return ProtocoloProcesso::latest('id')->firstOrFail();
    }

    private function documento(User $quem, ProtocoloProcesso $p, string $tipo = 'despacho', string $texto = '<p>Texto</p>'): ProtocoloDocumento
    {
        $this->actingAs($quem)->post(route('protocolo.documentos.store', $p), ['especie' => $tipo, 'titulo' => 'Doc ' . $tipo, 'conteudo' => $texto])->assertRedirect();

        return ProtocoloDocumento::latest('id')->firstOrFail();
    }

    public function test_tipos_de_documento_cadastraveis_com_modelo_e_texto_formatado_limpo(): void
    {
        $this->assertGreaterThanOrEqual(20, ProtocoloTipoDocumento::where('grupo', 'interno')->count());
        $p = $this->abrir($this->atendente);

        // O formulário já vem com o modelo preenchido
        $this->actingAs($this->atendente)->get(route('protocolo.documentos.create', [$p, 'especie' => 'convocacao']))
            ->assertOk()->assertSee('EDITAL DE CONVOCAÇÃO')->assertSee('Assembleia Geral');

        // Presidente cria um tipo novo; ele aparece no menu do processo
        $this->actingAs($this->presidente)->post(route('protocolo.config.tipodoc.store'), ['nome' => 'Termo de adesão', 'grupo' => 'interno', 'modelo' => '<p>Eu, [INTERESSADO], adiro...</p><script>x</script>'])->assertRedirect();
        $novo = ProtocoloTipoDocumento::where('nome', 'Termo de adesão')->firstOrFail();
        $this->assertStringNotContainsString('script', $novo->modelo);
        $this->actingAs($this->atendente)->get(route('protocolo.show', $p))->assertSee('Termo de adesão')->assertSee('Edital de convocação');

        // Texto formatado: negrito e lista ficam; script e evento saem
        $doc = $this->documento($this->atendente, $p, $novo->chave, '<p><strong>Negrito</strong> <a href="javascript:x" onclick="y">link</a></p><ol><li>Um</li></ol><script>alert(1)</script><img src=x onerror=alert(1)>');
        $this->assertSame('html', $doc->formato);
        $this->assertStringContainsString('<strong>Negrito</strong>', $doc->conteudo);
        $this->assertStringContainsString('<ol><li>Um</li></ol>', $doc->conteudo);
        $this->assertStringNotContainsString('script', $doc->conteudo);
        $this->assertStringNotContainsString('onclick', $doc->conteudo);
        $this->assertStringNotContainsString('<img', $doc->conteudo);
        $this->assertSame('Termo de adesão', $doc->especieDescricao());

        // Tipo desativado não aceita documento novo
        $this->actingAs($this->presidente)->put(route('protocolo.config.tipodoc.update', $novo), ['nome' => 'Termo de adesão', 'ativo' => 0])->assertRedirect();
        $this->actingAs($this->atendente)->post(route('protocolo.documentos.store', $p), ['especie' => $novo->chave, 'titulo' => 'X', 'conteudo' => '<p>x</p>'])->assertSessionHas('error');

        // Documento externo com tipo
        $this->actingAs($this->atendente)->post(route('protocolo.documentos.juntar', $p), [
            'tipo' => 'ext_comprovante', 'titulo' => 'Comprovante de pagamento',
            'arquivo' => \Illuminate\Http\UploadedFile::fake()->createWithContent('c.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertSessionHas('success');
        $this->assertSame('Comprovante', ProtocoloDocumento::latest('id')->first()->especieDescricao());
    }

    public function test_pedido_de_assinatura_e_assinatura_em_bloco_com_uma_senha(): void
    {
        $p = $this->abrir($this->atendente);
        $d1 = $this->documento($this->atendente, $p, 'oficio');
        $d2 = $this->documento($this->atendente, $p, 'memorando');

        // O advogado (outro setor, sem acesso ao processo restrito) recebe pedido e passa a ver o documento
        $this->actingAs($this->advogado)->get(route('protocolo.documentos.show', $d1))->assertForbidden();
        $this->actingAs($this->atendente)->post(route('protocolo.documentos.pedirAssinatura', $d1), ['user_id' => $this->advogado->id, 'cargo' => 'Assessor jurídico'])->assertSessionHas('success');
        $this->actingAs($this->advogado)->get(route('protocolo.paraAssinar'))->assertOk()->assertSee('Doc oficio')->assertSee('pedido por Atendente');
        $this->actingAs($this->advogado)->get(route('protocolo.documentos.show', $d1))->assertOk();

        // Senha errada: nada é assinado
        $this->actingAs($this->atendente)->post(route('protocolo.assinarEmBloco'), ['documentos' => [$d1->id, $d2->id], 'senha' => 'errada'])->assertSessionHas('error');
        $this->assertSame(0, $d1->assinaturas()->count());

        // Atendente assina os dois de uma vez
        $this->actingAs($this->atendente)->get(route('protocolo.paraAssinar'))->assertSee('Doc oficio')->assertSee('Doc memorando');
        $this->actingAs($this->atendente)->post(route('protocolo.assinarEmBloco'), ['documentos' => [$d1->id, $d2->id], 'senha' => 'senha-atendente', 'cargo' => 'Secretária'])->assertSessionHas('success');
        $this->assertSame('assinado', $d1->fresh()->status);
        $this->assertSame('assinado', $d2->fresh()->status);

        // Advogado assina pelo bloco; o pedido fica atendido
        $this->actingAs($this->advogado)->post(route('protocolo.assinarEmBloco'), ['documentos' => [$d1->id], 'senha' => 'senha-advogado'])->assertSessionHas('success');
        $this->assertSame(2, $d1->assinaturas()->count());
        $this->assertNotNull($d1->pedidosAssinatura()->first()->atendido_em);
        $this->actingAs($this->advogado)->get(route('protocolo.paraAssinar'))->assertSee('Nenhum documento esperando');
    }

    public function test_publicacao_para_os_associados_com_ciencia_e_no_site(): void
    {
        $ativo = Associado::forceCreate(['nome' => 'SOLDADO ATIVO', 'cpf' => '11144477735']);
        $fora = Associado::forceCreate(['nome' => 'EX ASSOCIADO', 'cpf' => '52998224725', 'desfiliado_em' => now()]);
        $socio = User::factory()->create(['associado_id' => $ativo->id]);
        $socio->assignRole('associado');

        $p = $this->abrir($this->presidente, 'Convocação AGO');
        $doc = $this->documento($this->presidente, $p, 'convocacao', '<p>Ficam convocados os associados...</p>');

        // Rascunho não publica; só a Presidência publica
        $this->actingAs($this->presidente)->post(route('protocolo.documentos.publicar', $doc), ['alcance' => 'todos'])->assertSessionHas('error');
        $this->actingAs($this->presidente)->post(route('protocolo.documentos.assinar', $doc), ['senha' => 'senha-presidente', 'cargo' => 'Presidente Executivo']);
        $this->actingAs($this->atendente)->post(route('protocolo.documentos.publicar', $doc), ['alcance' => 'todos'])->assertSessionHas('error');

        $this->actingAs($this->presidente)->post(route('protocolo.documentos.publicar', $doc), [
            'alcance' => 'todos', 'titulo' => 'Edital de convocação da AGO', 'exige_ciencia' => 1, 'no_site' => 1, 'canais' => ['email'],
        ])->assertRedirect();
        $pub = ProtocoloPublicacao::firstOrFail();
        $this->assertSame(1, $pub->total_destinatarios); // o desfiliado não recebe
        $this->assertDatabaseMissing('protocolo_publicacao_destinatarios', ['associado_id' => $fora->id]);
        Queue::assertPushed(EnviarComunicadoAssociado::class, 1);
        $this->assertTrue($p->andamentos()->where('tipo', 'publicacao')->exists());

        // O associado vê, abre e dá ciência
        $dest = ProtocoloPublicacaoDestinatario::firstOrFail();
        $this->actingAs($socio)->get('/dashboard'); // menu com o aviso
        $this->actingAs($socio)->get(route('comunicados.index'))->assertOk()->assertSee('Edital de convocação da AGO')->assertSee('dar ciência');
        $this->actingAs($socio)->get(route('comunicados.show', $dest))->assertOk()->assertSee('Ficam convocados')->assertSee('Presidente Executivo');
        $this->actingAs($socio)->post(route('comunicados.ciencia', $dest))->assertSessionHas('success');
        $this->assertNotNull($dest->fresh()->ciente_em);

        // Relatório para a Presidência e planilha
        $this->actingAs($this->presidente)->get(route('protocolo.publicacoes.show', $pub))->assertOk()->assertSee('SOLDADO ATIVO')->assertSee('Deram ciência');
        $this->actingAs($this->presidente)->get(route('protocolo.publicacoes.show', [$pub, 'formato' => 'csv']))->assertOk();

        // No site, sem login
        auth()->logout();
        $this->get(route('comunicados.site'))->assertOk()->assertSee('Edital de convocação da AGO');
        $this->get(route('comunicados.site.show', $pub))->assertOk()->assertSee('Ficam convocados');

        // Outro associado não abre o comunicado de quem não é ele
        $outro = User::factory()->create(['associado_id' => $fora->id]);
        $outro->assignRole('associado');
        $this->actingAs($outro)->get(route('comunicados.show', $dest))->assertNotFound();

        // Retirada: some do site e da área do associado
        $this->actingAs($this->presidente)->post(route('protocolo.publicacoes.retirar', $pub), ['motivo' => 'Data alterada'])->assertSessionHas('success');
        auth()->logout();
        $this->get(route('comunicados.site.show', $pub))->assertNotFound();
    }

    public function test_relacionar_anexar_desanexar_ciencia_acompanhamento_e_anotacao(): void
    {
        $a = $this->abrir($this->atendente, 'Pedido de auxílio');
        $b = $this->abrir($this->atendente, 'Pedido de auxílio – complemento');
        $this->documento($this->atendente, $b, 'informacao');

        // Relacionar (aceita o número curto)
        $this->actingAs($this->atendente)->post(route('protocolo.relacionar', $a), ['numero' => (int) $b->sequencial . '/' . $b->ano, 'motivo' => 'Mesmo interessado'])->assertSessionHas('success');
        $this->actingAs($this->atendente)->get(route('protocolo.show', $a))->assertSee($b->numero)->assertSee('Mesmo interessado');
        $this->actingAs($this->atendente)->get(route('protocolo.show', $b))->assertSee($a->numero);
        $this->actingAs($this->atendente)->post(route('protocolo.relacionar', $b), ['numero' => $a->numero])->assertSessionHas('error'); // já relacionados

        // Anexar B em A: B sai da caixa e seus documentos aparecem em A
        $this->actingAs($this->atendente)->post(route('protocolo.anexar', $a), ['numero' => $b->numero, 'motivo' => 'Mesmo assunto'])->assertSessionHas('success');
        $b->refresh();
        $this->assertSame('anexado', $b->status);
        $this->assertSame($a->id, (int) $b->anexado_a_id);
        $this->assertSame(0, $b->abertoEm()->count());
        $this->actingAs($this->atendente)->get(route('protocolo.show', $a))->assertSee('Processos anexados')->assertSee('Doc informacao');
        $this->actingAs($this->atendente)->get(route('protocolo.show', $b))->assertSee('anexado');

        // Só a Presidência desanexa
        $this->actingAs($this->atendente)->post(route('protocolo.desanexar', $b), ['motivo' => 'Anexado por engano'])->assertSessionHas('error');
        $this->protocolo->usuarios()->attach($this->presidente->id);
        $this->actingAs($this->presidente)->post(route('protocolo.desanexar', $b), ['motivo' => 'Anexado por engano'])->assertSessionHas('success');
        $this->assertSame('aberto', $b->fresh()->status);
        $this->assertNull($b->fresh()->anexado_a_id);

        // Ciência no processo (uma vez só)
        $this->actingAs($this->atendente)->post(route('protocolo.ciencia', $a))->assertSessionHas('success');
        $this->actingAs($this->atendente)->post(route('protocolo.ciencia', $a))->assertSessionHas('error');
        $this->assertTrue($a->andamentos()->where('tipo', 'ciencia')->exists());

        // Acompanhamento especial
        $this->actingAs($this->atendente)->post(route('protocolo.acompanhar', $a))->assertSessionHas('success');
        $this->actingAs($this->atendente)->get(route('protocolo.index', ['aba' => 'acompanhamento']))->assertOk()->assertSee('Acompanhamento especial')->assertSee($a->numero);
        $this->actingAs($this->atendente)->post(route('protocolo.acompanhar', $a));
        $this->actingAs($this->atendente)->get(route('protocolo.index', ['aba' => 'acompanhamento']))->assertDontSee($a->numero);

        // Anotação do setor
        $this->actingAs($this->atendente)->post(route('protocolo.anotar', $a), ['texto' => 'Ligar para o interessado na segunda', 'prioridade' => 1])->assertSessionHas('success');
        $this->actingAs($this->atendente)->get(route('protocolo.show', $a))->assertSee('Ligar para o interessado na segunda');
    }
}
