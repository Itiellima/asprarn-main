<?php

namespace Tests\Feature;

use App\Models\Aprovacao;
use App\Models\AprovacaoDelegacao;
use App\Models\Associado;
use App\Models\Auditoria;
use App\Models\MovimentacaoAssociado;
use App\Models\Regional;
use App\Models\Situacao;
use App\Models\User;
use App\Services\MovimentacaoAssociadoService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ajustes pedidos pelo presidente em 24/12/2026 */
class AjustesPresidenteTest extends TestCase
{
    use RefreshDatabase;

    private User $presidente;
    private User $moderador;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'conselho_fiscal']);
        $this->presidente = User::factory()->create();
        $this->presidente->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $this->presidente->assignRole('presidente');
        $this->moderador = User::factory()->create(['name' => 'Secretário-Geral']);
        $this->moderador->assignRole('moderador');
    }

    private function associado(string $nome = 'Fulano'): Associado
    {
        return Associado::forceCreate(['nome' => $nome, 'cpf' => (string) random_int(10000000000, 99999999999)]);
    }

    private function confirmado(User $u): static
    {
        return $this->actingAs($u)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_delegacao_por_tipo(): void
    {
        $a = $this->associado();
        $b = $this->associado('Beltrano');

        // Sem delegação: o moderador pede
        $this->actingAs($this->moderador)->post("/associado/{$a->id}/desfiliar", ['desfiliacao_data' => now()->toDateString(), 'desfiliacao_motivo' => 'A pedido do associado'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Pedido enviado'));
        $pedido = Aprovacao::firstOrFail();
        $this->confirmado($this->moderador)->post("/aprovacoes/{$pedido->id}/aprovar")->assertSessionHas('error');

        // O presidente delega só desfiliação e refiliação
        $this->confirmado($this->presidente)->post('/aprovacoes/delegar', ['user_id' => $this->moderador->id, 'tipos' => ['associado_desfiliacao', 'associado_refiliacao'], 'observacao' => 'Portaria 1/2027'])
            ->assertSessionHas('success');
        $this->assertSame(2, AprovacaoDelegacao::ativas()->count());
        $this->assertTrue(Auditoria::where('evento', 'delegacao_alterada')->exists());

        // Quem pediu não autoriza o próprio pedido
        $this->confirmado($this->moderador)->post("/aprovacoes/{$pedido->id}/aprovar")
            ->assertSessionHas('error', 'Quem fez o pedido não pode autorizá-lo.');

        // Agora ele desfilia direto e vê/decide pedidos desse tipo feitos por outros
        $this->actingAs($this->moderador)->post("/associado/{$b->id}/desfiliar", ['desfiliacao_data' => now()->toDateString(), 'desfiliacao_motivo' => 'A pedido do associado'])
            ->assertSessionHas('success', fn ($m) => str_starts_with($m, 'Feito'));
        $this->assertNotNull($b->fresh()->desfiliado_em);

        // Mas não apaga associado (não delegado)
        $this->actingAs($this->moderador)->get('/aprovacoes')->assertOk();
        $this->assertFalse(app(\App\Services\AprovacaoService::class)->podeDecidir($this->moderador, 'associado_exclusao'));

        // Retirar a delegação
        $this->confirmado($this->presidente)->post('/aprovacoes/delegar', ['user_id' => $this->moderador->id])->assertSessionHas('success', 'Delegação retirada.');
        $this->assertSame(0, AprovacaoDelegacao::ativas()->count());
        $this->assertFalse(app(\App\Services\AprovacaoService::class)->podeDecidir($this->moderador, 'associado_desfiliacao'));

        // Só presidente delega
        $this->confirmado($this->moderador)->post('/aprovacoes/delegar', ['user_id' => $this->moderador->id, 'tipos' => ['associado_exclusao']])->assertRedirect();
        $this->assertSame(0, AprovacaoDelegacao::ativas()->count());
    }

    public function test_conferencia_dos_inativos_da_carga_inicial(): void
    {
        $inativo = Situacao::create(['nome' => 'INATIVO']);
        $reserva = $this->associado('Militar da Reserva');
        $saiu = $this->associado('Saiu da ASPRA');
        foreach ([$reserva, $saiu] as $x) {
            $x->situacoes()->attach($inativo->id, ['data_inicio' => '2025-03-10']);
        }

        // Carga inicial (como rodou na instalação) e depois os ajustes
        $carga = require database_path('migrations/2026_12_22_100100_create_movimentacoes_associados_table.php');
        $carga->down();
        $carga->up();
        $ajuste = require database_path('migrations/2026_12_28_100000_ajustes_do_presidente.php');
        $ajuste->up();

        $this->assertSame(2, MovimentacaoAssociado::where('conferir', true)->count());

        // Moderador sem delegação não confere
        $this->actingAs($this->moderador)->get('/associados/conferir-desfiliacoes')->assertForbidden();

        $this->actingAs($this->presidente)->get('/associados/conferir-desfiliacoes')->assertOk()
            ->assertSee('2 a conferir')->assertSee('Militar da Reserva')->assertSee('Saiu da ASPRA');

        $movReserva = MovimentacaoAssociado::where('associado_id', $reserva->id)->where('tipo', 'desfiliacao')->firstOrFail();
        $this->actingAs($this->presidente)->post("/associados/conferir-desfiliacoes/{$movReserva->id}/manter", ['situacao_militar' => 'reserva'])
            ->assertSessionHas('success');
        $reserva->refresh();
        $this->assertNull($reserva->desfiliado_em);
        $this->assertSame('reserva', $reserva->situacao_militar);
        $this->assertTrue($reserva->situacoes()->whereKey($inativo->id)->exists(), 'INATIVO continua: é a etiqueta do militar inativo');
        $this->assertSame(0, MovimentacaoAssociado::where('associado_id', $reserva->id)->where('tipo', 'desfiliacao')->count());

        $movSaiu = MovimentacaoAssociado::where('associado_id', $saiu->id)->where('tipo', 'desfiliacao')->firstOrFail();
        $this->actingAs($this->presidente)->post("/associados/conferir-desfiliacoes/{$movSaiu->id}/confirmar", ['motivo' => 'Inadimplência'])
            ->assertSessionHas('success');
        $this->assertNotNull($saiu->fresh()->desfiliado_em);
        $this->assertTrue($saiu->situacoes()->where('nome', 'DESFILIADO')->exists());
        $this->assertSame('Inadimplência', $movSaiu->fresh()->motivo);
        $this->assertFalse($movSaiu->fresh()->conferir);

        $this->assertSame(2, Auditoria::where('evento', 'desfiliacao_conferida')->count());
        $this->actingAs($this->presidente)->post("/associados/conferir-desfiliacoes/{$movSaiu->id}/confirmar")->assertSessionHas('error');
    }

    public function test_situacao_militar_na_ficha_nao_desfilia(): void
    {
        $a = $this->associado();
        $this->actingAs($this->moderador)->post("/associado/{$a->id}/situacao-militar", ['situacao_militar' => 'reformado'])->assertSessionHas('success');
        $this->assertSame('reformado', $a->fresh()->situacao_militar);
        $this->assertNull($a->fresh()->desfiliado_em);
        $this->actingAs($this->presidente)->get("/associado/show/{$a->id}")->assertOk()->assertSee('Situação militar')->assertSee('Reformado');
    }

    public function test_conselho_fiscal_so_na_sede_e_cargo_na_regional(): void
    {
        $sede = Regional::where('matriz', true)->firstOrFail();
        $caico = Regional::where('matriz', false)->firstOrFail();
        $tesoureiro = User::factory()->create(['regional_id' => $caico->id]);
        $tesoureiro->assignRole('financeiro');

        // CF numa regional: recusado
        $this->confirmado($this->presidente)->post("/usuarios/{$tesoureiro->id}/role", ['roles' => ['financeiro', 'conselho_fiscal']])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'só da sede estadual'));
        $this->assertFalse($tesoureiro->fresh()->hasRole('conselho_fiscal'));

        // Cargo na regional
        $this->actingAs($this->presidente)->post("/usuarios/{$tesoureiro->id}/regional-cargo", ['regional_cargo' => 'Tesoureiro'])->assertSessionHas('success');
        $this->assertSame('Tesoureiro', $tesoureiro->fresh()->regional_cargo);

        // Conselheiro da sede vê todas as regionais; não pode ir para uma regional
        $cf = User::factory()->create(['regional_id' => $sede->id]);
        $cf->assignRole('conselho_fiscal');
        $this->assertTrue($cf->veTodasRegionais());
        $this->actingAs($this->presidente)->post("/usuarios/{$cf->id}/regional", ['regional_id' => $caico->id])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'só da sede estadual'));
        $this->assertSame($sede->id, $cf->fresh()->regional_id);

        // Usuário da Sede não tem cargo de regional
        $this->actingAs($this->presidente)->post("/usuarios/{$cf->id}/regional-cargo", ['regional_cargo' => 'Presidente'])->assertSessionHas('error');
    }

    public function test_presidente_ve_todos_os_pedidos_de_autorizacao_para_fiscalizar(): void
    {
        // O cargo no Conselho Fiscal quem decide é o presidente do CF, mas o presidente da ASPRA acompanha
        Aprovacao::forceCreate(['tipo' => 'usuario_conselho_cargo', 'descricao' => 'Cargo de Fulano no Conselho Fiscal', 'status' => 'pendente', 'solicitado_por' => $this->moderador->id]);

        $this->actingAs($this->presidente)->get(route('aprovacoes.index'))->assertOk()->assertSee('Cargo de Fulano no Conselho Fiscal');
    }

    public function test_presidencia_zera_a_verificacao_em_duas_etapas_com_auditoria(): void
    {
        $alvo = User::factory()->create(['name' => 'Tesoureira', 'password' => 'senha-antiga-123']);
        $alvo->forceFill(['two_factor_secret' => encrypt('segredo'), 'two_factor_recovery_codes' => encrypt('[]'), 'two_factor_confirmed_at' => now()])->save();
        $alvo->assignRole('financeiro');
        $senhaAntes = $alvo->password;

        // Só a Presidência, e com a senha confirmada
        $this->actingAs($this->presidente)->post(route('usuarios.zerarDuasEtapas', $alvo), ['motivo' => 'Trocou de celular'])->assertRedirect(route('password.confirm'));
        $this->confirmado($this->moderador)->post(route('usuarios.zerarDuasEtapas', $alvo), ['motivo' => 'Trocou de celular'])->assertRedirect(route('index'));
        $this->assertNotNull($alvo->fresh()->two_factor_confirmed_at);

        $this->confirmado($this->presidente)->post(route('usuarios.zerarDuasEtapas', $alvo), ['motivo' => ''])->assertSessionHasErrors('motivo');
        $this->confirmado($this->presidente)->post(route('usuarios.zerarDuasEtapas', $alvo), ['motivo' => 'Trocou de celular'])->assertSessionHas('success');

        $alvo->refresh();
        $this->assertNull($alvo->two_factor_secret);
        $this->assertNull($alvo->two_factor_confirmed_at);
        $this->assertSame($senhaAntes, $alvo->password);
        $this->assertTrue(Auditoria::where('evento', 'dois_fatores_zerado')->where('recurso_id', $alvo->id)->where('user_id', $this->presidente->id)->exists());
    }

    public function test_presidencia_cria_advogado_e_estagiario_que_nao_sao_associados(): void
    {
        \Illuminate\Support\Facades\Http::fake();

        // Só a Presidência
        $this->actingAs($this->moderador)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('usuarios.criarEquipe'), ['nome' => 'Dra. Fulana de Tal', 'email' => 'fulana@adv.test', 'perfil' => 'advogado', 'oab' => '9999'])
            ->assertRedirect(route('index'));
        $this->assertDatabaseMissing('users', ['email' => 'fulana@adv.test']);

        // Advogado sem OAB é recusado
        $this->confirmado($this->presidente)->post(route('usuarios.criarEquipe'), ['nome' => 'Dra. Fulana de Tal', 'email' => 'fulana@adv.test', 'perfil' => 'advogado'])
            ->assertSessionHasErrors('oab');

        $this->confirmado($this->presidente)->post(route('usuarios.criarEquipe'), [
            'nome' => 'Dra. Fulana de Tal', 'email' => 'Fulana@Adv.test', 'perfil' => 'advogado', 'oab' => '9999', 'oab_uf' => 'rn', 'telefone' => '84999990000', 'agenda' => '1',
        ])->assertSessionHas('linkAcesso');

        $adv = User::where('email', 'fulana@adv.test')->firstOrFail();
        $this->assertTrue($adv->hasRole('advogado'));
        $this->assertNull($adv->associado_id);
        $this->assertSame(['9999', 'RN'], [$adv->oab, $adv->oab_uf]);
        $this->assertTrue(\App\Models\Advogado::where('user_id', $adv->id)->where('nome', 'Dra. Fulana de Tal')->exists());
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'fulana@adv.test']);
        $this->assertTrue(Auditoria::where('evento', 'equipe_criada')->where('recurso_id', $adv->id)->exists());
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r['email'] === 'fulana@adv.test' && $r['evento'] === 'reset_password');

        // Estagiário: sem OAB, sem agenda
        $this->confirmado($this->presidente)->post(route('usuarios.criarEquipe'), ['nome' => 'Beltrano Estudante', 'email' => 'beltrano@ufrn.test', 'perfil' => 'estagiario'])->assertSessionHas('linkAcesso');
        $est = User::where('email', 'beltrano@ufrn.test')->firstOrFail();
        $this->assertTrue($est->hasRole('estagiario'));
        $this->assertNull($est->oab);

        // E-mail repetido é recusado; reenviar acesso gera novo link
        $this->confirmado($this->presidente)->post(route('usuarios.criarEquipe'), ['nome' => 'Outro Nome Aqui', 'email' => 'beltrano@ufrn.test', 'perfil' => 'estagiario'])->assertSessionHasErrors('email');
        $this->confirmado($this->presidente)->post(route('usuarios.reenviarAcesso', $est))->assertSessionHas('linkAcesso');
    }

    public function test_associado_da_planilha_ganha_acesso_e_equipe_liga_a_ficha(): void
    {
        \Illuminate\Support\Facades\Http::fake();
        // Associada que veio da carga da planilha: ficha sem login
        $associada = Associado::forceCreate(['nome' => 'ASSOCIADA DE TESTE', 'cpf' => '11144477735']);
        $associada->contato()->create(['email' => 'Associada@Exemplo.com']);

        $this->actingAs($this->moderador)->get(route('associado.show', $associada->id))->assertOk()->assertSee('Criar acesso ao sistema');
        $this->actingAs($this->moderador)->post(route('associado.criarAcesso', $associada->id))->assertSessionHas('success');
        $u = User::where('associado_id', $associada->id)->firstOrFail();
        $this->assertSame('associada@exemplo.com', $u->email);
        $this->assertTrue($u->hasRole('associado'));
        $this->assertTrue((bool) $u->trocar_senha);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('11144477735', $u->password));
        $this->assertTrue(Auditoria::where('evento', 'acesso_criado')->where('recurso_id', $associada->id)->exists());
        // De novo: já tem
        $this->actingAs($this->moderador)->post(route('associado.criarAcesso', $associada->id))->assertSessionHas('error');

        // "Novo usuário da equipe" com CPF de associado sem login: liga à ficha
        $outro = Associado::forceCreate(['nome' => 'DR BELTRANO ASSOCIADO', 'cpf' => '52998224725']);
        $this->confirmado($this->presidente)->post(route('usuarios.criarEquipe'), [
            'nome' => 'Dr. Beltrano', 'email' => 'beltrano@adv.test', 'cpf' => '529.982.247-25', 'perfil' => 'advogado', 'oab' => '7777',
        ])->assertSessionHas('linkAcesso');
        $beltrano = User::where('email', 'beltrano@adv.test')->firstOrFail();
        $this->assertSame((int) $outro->id, (int) $beltrano->associado_id);
        $this->assertTrue($beltrano->hasRole('advogado') && $beltrano->hasRole('associado'));

        // Associado que já tem conta: manda marcar o perfil na lista
        $this->confirmado($this->presidente)->post(route('usuarios.criarEquipe'), [
            'nome' => 'Associada de Teste', 'email' => 'outro@adv.test', 'cpf' => '111.444.777-35', 'perfil' => 'advogado', 'oab' => '8888',
        ])->assertSessionHasErrors('cpf'); // aparece dentro do quadro "Novo usuário da equipe"
        $this->confirmado($this->presidente)->withSession(['errors' => (new \Illuminate\Support\ViewErrorBag)->put('default', new \Illuminate\Support\MessageBag(['email' => 'Já existe um usuário com este e-mail.']))])
            ->get(route('usuarios.index'))->assertSee('Já existe um usuário com este e-mail.');
    }
}
