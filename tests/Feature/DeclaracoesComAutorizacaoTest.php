<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\DocumentoAssociadoPedido;
use App\Models\DocumentoAssociadoTipo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DeclaracoesComAutorizacaoTest extends TestCase
{
    use RefreshDatabase;

    private function associadoComLogin(): array
    {
        foreach (['presidente', 'associado', 'moderador'] as $r) {
            Role::findOrCreate($r);
        }
        $a = Associado::forceCreate(['nome' => 'Fulano Documento', 'cpf' => (string) random_int(10000000000, 99999999999)]);
        $u = User::factory()->create(['associado_id' => $a->id]);
        $u->assignRole('associado');

        return [$a, $u];
    }

    public function test_associado_pede_presidente_autoriza_e_associado_baixa(): void
    {
        [$a, $u] = $this->associadoComLogin();
        $tipo = DocumentoAssociadoTipo::where('chave', 'declaracao')->first();

        $this->actingAs($u)->get(route('meus-documentos.index'))->assertOk()->assertSee('Declaração de associado');
        $this->actingAs($u)->post(route('meus-documentos.pedir', $tipo), ['finalidade' => 'Banco'])->assertRedirect();
        $pedido = DocumentoAssociadoPedido::firstOrFail();
        $this->assertSame('pendente', $pedido->status);

        // Antes de autorizar não baixa
        $this->actingAs($u)->get(route('meus-documentos.baixar', $pedido))->assertRedirect(route('meus-documentos.index'));
        // Associado comum não decide
        $this->actingAs($u)->get(route('pedidos-documentos.index'))->assertForbidden();

        $p = User::factory()->create(['two_factor_confirmed_at' => now()]);
        $p->assignRole('presidente');
        $this->actingAs($p)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('pedidos-documentos.decidir', $pedido), ['decisao' => 'autorizar'])->assertRedirect();
        $this->assertSame('autorizado', $pedido->fresh()->status);
        $this->assertDatabaseHas('notificacoes', ['associado_id' => $a->id, 'titulo' => 'Documento autorizado']);

        $this->actingAs($u)->get(route('meus-documentos.baixar', $pedido))->assertOk()->assertSee($a->nome);
        $this->assertSame(1, $pedido->fresh()->downloads);
    }

    public function test_diretor_responsavel_autoriza_so_o_seu_e_recusa_exige_motivo(): void
    {
        [$a, $u] = $this->associadoComLogin();
        $diretor = User::factory()->create();
        $diretor->assignRole('moderador');
        $sesc = DocumentoAssociadoTipo::where('chave', 'sesc')->first();
        $sesc->update(['responsavel_user_id' => $diretor->id]);
        $outro = DocumentoAssociadoTipo::where('chave', 'unp')->first();

        $this->actingAs($u)->post(route('meus-documentos.pedir', $sesc));
        $this->actingAs($u)->post(route('meus-documentos.pedir', $outro));
        [$pSesc, $pUnp] = [DocumentoAssociadoPedido::where('tipo_id', $sesc->id)->first(), DocumentoAssociadoPedido::where('tipo_id', $outro->id)->first()];

        $this->actingAs($diretor)->get(route('pedidos-documentos.index'))->assertOk()->assertSee('Declaração para o SESC')->assertDontSee('UnP');
        $s = ['auth.password_confirmed_at' => time()];
        $this->actingAs($diretor)->withSession($s)->post(route('pedidos-documentos.decidir', $pUnp), ['decisao' => 'autorizar']);
        $this->assertSame('pendente', $pUnp->fresh()->status);

        $this->actingAs($diretor)->withSession($s)->post(route('pedidos-documentos.decidir', $pSesc), ['decisao' => 'recusar']);
        $this->assertSame('pendente', $pSesc->fresh()->status);
        $this->actingAs($diretor)->withSession($s)->post(route('pedidos-documentos.decidir', $pSesc), ['decisao' => 'recusar', 'observacao' => 'Mensalidade em atraso']);
        $this->assertSame('recusado', $pSesc->fresh()->status);
    }

    public function test_sem_exigencia_libera_na_hora_e_indisponivel_nao_aparece(): void
    {
        [$a, $u] = $this->associadoComLogin();
        $tipo = DocumentoAssociadoTipo::where('chave', 'declaracao')->first();
        $tipo->update(['exige_autorizacao' => false]);
        DocumentoAssociadoTipo::where('chave', 'desfiliacao')->update(['disponivel' => false]);

        $this->actingAs($u)->post(route('meus-documentos.pedir', $tipo));
        $this->assertSame('autorizado', DocumentoAssociadoPedido::first()->status);
        $this->actingAs($u)->get(route('meus-documentos.index'))->assertDontSee('Requerimento de desfiliação');
    }

    public function test_cadastros_edita_documentos(): void
    {
        Role::findOrCreate('presidente');
        $p = User::factory()->create(['two_factor_confirmed_at' => now()]);
        $p->assignRole('presidente');
        $tipo = DocumentoAssociadoTipo::where('chave', 'sesc')->first();
        $this->actingAs($p)->get(route('cadastros.index'))->assertOk()->assertSee('Documentos que o associado baixa');
        $this->actingAs($p)->post(route('cadastros.documentos'), ['docs' => [$tipo->id => [
            'nome' => 'Declaração SESC', 'disponivel' => 1, 'exige_autorizacao' => 0, 'validade_dias' => 10, 'ordem' => 5]]])->assertRedirect();
        $tipo->refresh();
        $this->assertSame('Declaração SESC', $tipo->nome);
        $this->assertFalse($tipo->exige_autorizacao);
        $this->assertSame(10, (int) $tipo->validade_dias);
    }

    public function test_exportar_e_importar_conta_mantem_senha_e_perfis(): void
    {
        Role::findOrCreate('advogado');
        Role::findOrCreate('associado');
        $a = Associado::forceCreate(['nome' => 'Lu Teste', 'cpf' => '123.456.789-09']);
        $u = User::factory()->create(['email' => 'lu@teste.com', 'associado_id' => $a->id, 'password' => bcrypt('SenhaDela#1')]);
        $u->syncRoles(['advogado', 'associado']);
        $hash = $u->password;

        $this->artisan('aspra:exportar-usuario', ['email' => ['lu@teste.com'], '--arquivo' => 'storage/app/teste-export.json'])->assertSuccessful();
        // simula a outra instalação: a conta não existe lá
        DB::table('model_has_roles')->where('model_id', $u->id)->delete();
        DB::table('users')->where('id', $u->id)->delete();

        $this->artisan('aspra:importar-usuario', ['arquivo' => 'storage/app/teste-export.json'])->assertSuccessful();
        $novo = User::where('email', 'lu@teste.com')->firstOrFail();
        $this->assertSame($hash, $novo->password);
        $this->assertEquals($a->id, $novo->associado_id);
        $this->assertTrue($novo->hasRole('advogado') && $novo->hasRole('associado'));
        @unlink(base_path('storage/app/teste-export.json'));
    }

    public function test_cria_documento_novo_com_texto_e_exclui(): void
    {
        [$a, $u] = $this->associadoComLogin();
        $p = User::factory()->create(['two_factor_confirmed_at' => now()]);
        $p->assignRole('presidente');

        $this->actingAs($p)->get(route('cadastros.documentos.novo'))->assertOk()->assertSee('[NOME]');
        $this->actingAs($p)->post(route('cadastros.documentos.criar'), ['nome' => 'Declaração de quitação', 'modelo' => ''])->assertSessionHasErrors('modelo');
        $this->actingAs($p)->post(route('cadastros.documentos.criar'), [
            'nome' => 'Declaração de quitação',
            'modelo' => '<h3>DECLARAÇÃO DE QUITAÇÃO</h3><p>Declaramos que [NOME], CPF [CPF], está em dia.<script>alert(1)</script></p><p>[DATA_EXTENSO]</p>',
        ])->assertRedirect();
        $tipo = DocumentoAssociadoTipo::where('nome', 'Declaração de quitação')->firstOrFail();
        $this->assertFalse($tipo->do_sistema);
        $this->assertStringNotContainsString('<script', $tipo->modelo);

        $this->actingAs($u)->post(route('meus-documentos.pedir', $tipo));
        $pedido = DocumentoAssociadoPedido::where('tipo_id', $tipo->id)->firstOrFail();
        $this->actingAs($p)->withSession(['auth.password_confirmed_at' => time()])->post(route('pedidos-documentos.decidir', $pedido), ['decisao' => 'autorizar']);
        $this->actingAs($u)->get(route('meus-documentos.baixar', $pedido))->assertOk()
            ->assertSee('DECLARAÇÃO DE QUITAÇÃO')->assertSee($a->nome)->assertDontSee('[NOME]');

        // Já pedido: não apaga
        $this->actingAs($p)->delete(route('cadastros.documentos.excluir', $tipo))->assertSessionHasErrors('documento');
        $this->assertNotNull($tipo->fresh());

        // Nunca pedido: apaga
        $unp = DocumentoAssociadoTipo::where('chave', 'unp')->first();
        $this->actingAs($p)->delete(route('cadastros.documentos.excluir', $unp))->assertRedirect();
        $this->assertNull($unp->fresh());

        // Documento do sistema: texto em branco mantém a tela original
        $sesc = DocumentoAssociadoTipo::where('chave', 'sesc')->first();
        $this->actingAs($p)->post(route('cadastros.documentos.salvarModelo', $sesc), ['nome' => 'Declaração para o SESC', 'modelo' => ''])->assertRedirect();
        $this->assertNull($sesc->fresh()->modelo);
    }
}
