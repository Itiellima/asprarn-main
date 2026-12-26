<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\Cobranca;
use App\Models\CobrancaConfig;
use App\Models\CobrancaTipo;
use App\Models\ContadorConfig;
use App\Models\FinanceiroContaBancaria;
use App\Models\FinanceiroLancamento;
use App\Models\Pagamento;
use App\Models\User;
use App\Support\PixEstatico;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use ZipArchive;

/** Cobranças aos associados, integração bancária, OFX, exportações e acesso do contador (25/12/2026) */
class CobrancasContadorTest extends TestCase
{
    use RefreshDatabase;

    private User $fin;
    private Associado $assoc;
    private User $userAssoc;
    private CobrancaTipo $mensalidade;
    private FinanceiroContaBancaria $conta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->fin = User::factory()->create(['name' => 'Tesoureira']);
        $this->fin->assignRole('financeiro');
        $this->assoc = Associado::forceCreate(['nome' => 'JOAO BATISTA FERREIRA', 'cpf' => '52998224725']);
        $this->userAssoc = User::factory()->create(['associado_id' => $this->assoc->id]);
        $this->userAssoc->assignRole('associado');
        $this->mensalidade = CobrancaTipo::where('nome', 'Mensalidade social')->firstOrFail();
        $this->mensalidade->update(['valor' => 35.00]);
        $this->conta = FinanceiroContaBancaria::create(['nome' => 'Banco do Brasil', 'tipo' => 'corrente', 'banco' => '001', 'agencia' => '1234', 'conta' => '99999-9']);
        CobrancaConfig::atual()->update(['pix_chave' => '05786841000163', 'dados_transferencia' => "Banco do Brasil\nAg 1234 C/C 99999-9", 'conta_bancaria_id' => $this->conta->id]);
    }

    private function criar(string $comp = '2027-03'): Cobranca
    {
        $this->actingAs($this->fin)->post(route('cobrancas.store'), ['associado' => '529.982.247-25', 'tipo_id' => $this->mensalidade->id, 'competencia' => $comp])->assertRedirect();

        return Cobranca::latest('id')->firstOrFail();
    }

    public function test_pix_estatico_tem_crc_valido(): void
    {
        $p = PixEstatico::gerar('05786841000163', 'ASPRA PM RN', 'NATAL', 35.0, 'ASPRA0000012027');
        $this->assertStringStartsWith('000201', $p);
        $this->assertStringContainsString('540535.00', $p);
        $this->assertSame(PixEstatico::crc16(substr($p, 0, -4)), substr($p, -4));
    }

    public function test_cobranca_manual_associado_paga_e_baixa_vira_receita(): void
    {
        $c = $this->criar();
        $this->assertSame('pendente', $c->status);
        $this->assertSame('35.00', (string) $c->valor);
        $this->assertNotEmpty($c->pix_copia_cola);
        $this->assertSame('2027-03-10', $c->vencimento->toDateString());

        // Não cobra o mesmo mês duas vezes
        $this->actingAs($this->fin)->post(route('cobrancas.store'), ['associado' => '52998224725', 'tipo_id' => $this->mensalidade->id, 'competencia' => '2027-03'])->assertSessionHas('error');

        // O associado vê e paga na Minha Página
        $this->actingAs($this->userAssoc)->get(route('minhas-cobrancas.index'))->assertOk()->assertSee('Mensalidade social 03/2027');
        $this->actingAs($this->userAssoc)->get(route('minhas-cobrancas.show', $c))->assertOk()->assertSee($c->pix_copia_cola)->assertSee('Ag 1234');
        $outro = User::factory()->create(['associado_id' => Associado::forceCreate(['nome' => 'Outro', 'cpf' => '11144477735'])->id]);
        $outro->assignRole('associado');
        $this->actingAs($outro)->get(route('minhas-cobrancas.show', $c))->assertForbidden();

        $this->actingAs($this->fin)->post(route('cobrancas.baixar', $c), ['pago_em' => now()->toDateString(), 'valor_pago' => 35, 'forma' => 'pix'])->assertSessionHas('success');
        $this->assertSame('paga', $c->fresh()->status);
        $pag = Pagamento::where('associado_id', $this->assoc->id)->firstOrFail();
        $this->assertSame('mensalidade', $pag->tipo);
        $this->assertTrue(FinanceiroLancamento::where('origem', 'pagamento')->where('origem_id', $pag->id)->where('situacao', 'pago')->exists());
        $this->assertDatabaseHas('notificacoes', ['associado_id' => $this->assoc->id, 'titulo' => 'Pagamento recebido']);
    }

    public function test_asaas_registra_boleto_pix_cartao_e_webhook_baixa(): void
    {
        config(['services.asaas.key' => '$aact_teste', 'services.asaas.webhook_token' => str_repeat('t', 32)]);
        CobrancaConfig::atual()->update(['provedor' => 'asaas']);
        Http::fake([
            '*/customers?*' => Http::response(['data' => []]),
            '*/customers' => Http::response(['id' => 'cus_1']),
            '*/payments' => Http::response(['id' => 'pay_1', 'invoiceUrl' => 'https://asaas/i/pay_1', 'bankSlipUrl' => 'https://asaas/b/pay_1.pdf']),
            '*/payments/pay_1/identificationField' => Http::response(['identificationField' => '00190.00009 01234.567890 12345.678901 1 99990000003500']),
            '*/payments/pay_1/pixQrCode' => Http::response(['payload' => '000201PIXASAAS', 'encodedImage' => 'iVBOR']),
        ]);
        $c = $this->criar();
        $this->assertSame('pay_1', $c->provedor_id);
        $this->assertSame('https://asaas/i/pay_1', $c->link_pagamento);
        $this->assertNotNull($c->linha_digitavel);
        $this->actingAs($this->userAssoc)->get(route('minhas-cobrancas.show', $c))->assertOk()->assertSee('Baixar o boleto')->assertSee('Pagar online');

        $this->postJson('/api/cobrancas/asaas', ['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_1', 'value' => 35, 'billingType' => 'PIX', 'paymentDate' => now()->toDateString()]])->assertStatus(401);
        $this->postJson('/api/cobrancas/asaas', ['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_1', 'value' => 35, 'billingType' => 'PIX', 'paymentDate' => now()->toDateString()]],
            ['asaas-access-token' => str_repeat('t', 32)])->assertOk();
        $this->assertSame('paga', $c->fresh()->status);
        $this->assertSame('provedor', $c->fresh()->baixa_origem);
    }

    public function test_lote_pula_quem_ja_tem(): void
    {
        Associado::forceCreate(['nome' => 'MARIA DAS GRACAS', 'cpf' => '11144477735']);
        $this->criar('2027-04');
        $this->actingAs($this->fin)->post(route('cobrancas.lote'), ['tipo_id' => $this->mensalidade->id, 'competencia' => '2027-04'])->assertSessionHas('success');
        $this->assertSame(2, Cobranca::whereDate('competencia', '2027-04-01')->count());
    }

    private function ofx(string $trn): UploadedFile
    {
        $conteudo = "OFXHEADER:100\nDATA:OFXSGML\n\n<OFX><BANKMSGSRSV1><STMTTRNRS><STMTRS><BANKACCTFROM><BANKID>001<ACCTID>99999</BANKACCTFROM><BANKTRANLIST><DTSTART>20270301<DTEND>20270331\n{$trn}</BANKTRANLIST></STMTRS></STMTTRNRS></BANKMSGSRSV1></OFX>";

        return UploadedFile::fake()->createWithContent('extrato.ofx', $conteudo);
    }

    public function test_ofx_sugere_cobranca_baixa_lanca_e_nao_repete(): void
    {
        $c = $this->criar();
        $num = 'ASPRA' . str_replace('/', '', $c->numero);
        $arq = $this->ofx("<STMTTRN><TRNTYPE>CREDIT<DTPOSTED>20270305120000<TRNAMT>35.00<FITID>A1<MEMO>PIX RECEBIDO JOAO B FERREIRA {$num}</STMTTRN>\n<STMTTRN><TRNTYPE>DEBIT<DTPOSTED>20270306<TRNAMT>-120,50<FITID>A2<MEMO>COSERN ENERGIA</STMTTRN>");
        $this->actingAs($this->fin)->post(route('financeiro.ofx.ler'), ['conta_id' => $this->conta->id, 'arquivo' => $arq])->assertRedirect();
        $chave = session('previa_ofx');
        $this->actingAs($this->fin)->withSession(['previa_ofx' => $chave])->get(route('financeiro.ofx.index'))->assertOk()->assertSee('Baixar a cobrança ' . $c->numero)->assertSee('COSERN');

        $this->actingAs($this->fin)->post(route('financeiro.ofx.gravar'), ['chave' => $chave, 'acao' => ['A1' => 'cobranca', 'A2' => 'lancamento'], 'cobranca' => ['A1' => $c->id]])->assertSessionHas('success');
        $this->assertSame('paga', $c->fresh()->status);
        $this->assertSame('extrato', $c->fresh()->baixa_origem);
        $this->assertTrue(FinanceiroLancamento::where('origem', 'ofx')->where('tipo', 'despesa')->where('valor', 120.50)->exists());

        // o mesmo extrato de novo: nada duplica
        $this->actingAs($this->fin)->post(route('financeiro.ofx.ler'), ['conta_id' => $this->conta->id, 'arquivo' => $this->ofx("<STMTTRN><TRNTYPE>DEBIT<DTPOSTED>20270306<TRNAMT>-120.50<FITID>A2<MEMO>COSERN ENERGIA</STMTTRN>")]);
        $this->actingAs($this->fin)->post(route('financeiro.ofx.gravar'), ['chave' => session('previa_ofx'), 'acao' => ['A2' => 'lancamento']]);
        $this->assertSame(1, FinanceiroLancamento::where('origem', 'ofx')->count());
    }

    public function test_planilha_importa_e_exportacoes_saem_sem_cpf(): void
    {
        $csv = UploadedFile::fake()->createWithContent('lanc.csv', "Data;Descrição;Valor;Categoria;Conta\n05/03/2027;Material de escritório;-89,90;Material;Banco do Brasil\n10/03/2027;Doação recebida;500,00;Doações;Banco do Brasil\n");
        $this->actingAs($this->fin)->post(route('financeiro.importar-planilha.ler'), ['arquivo' => $csv])->assertRedirect();
        $chave = session('previa_planilha');
        $this->actingAs($this->fin)->post(route('financeiro.importar-planilha.gravar'), ['chave' => $chave, 'linhas' => ['0', '1']])->assertRedirect(route('lancamentos.index'));
        $this->assertSame(2, FinanceiroLancamento::where('origem', 'planilha')->count());
        $this->assertTrue(FinanceiroLancamento::where('descricao', 'Material de escritório')->where('tipo', 'despesa')->where('conta_id', $this->conta->id)->exists());

        $c = $this->criar('2027-03');
        $this->actingAs($this->fin)->post(route('cobrancas.baixar', $c), ['pago_em' => '2027-03-08', 'valor_pago' => 35, 'forma' => 'pix']);
        $q = ['de' => '2027-03-01', 'ate' => '2027-03-31', 'nomes' => 0];

        $x = $this->actingAs($this->fin)->get(route('financeiro.exportar.baixar', ['formato' => 'xlsx'] + $q));
        $x->assertOk();
        $tmp = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($tmp, $x->getContent());
        $z = new ZipArchive();
        $this->assertTrue($z->open($tmp) === true);
        $aba = $z->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('Material de escritório', $aba);
        $this->assertStringNotContainsString('JOAO BATISTA', $aba);
        $this->assertStringNotContainsString('52998224725', $aba . $z->getFromName('xl/worksheets/sheet4.xml'));

        $ofx = $this->actingAs($this->fin)->get(route('financeiro.exportar.baixar', ['formato' => 'ofx', 'conta_id' => $this->conta->id] + $q))->getContent();
        $this->assertStringContainsString('<TRNAMT>-89.90', $ofx);
        $this->assertStringContainsString('<BANKID>001', $ofx);
        $this->actingAs($this->fin)->get(route('financeiro.exportar.baixar', ['formato' => 'csv'] + $q))->assertOk()->assertSee('Doação recebida');
        $this->actingAs($this->fin)->get(route('financeiro.exportar.baixar', ['formato' => 'pdf'] + $q))->assertOk()->assertSee('Relatório financeiro')->assertSee('Salvar como PDF');
        $pac = $this->actingAs($this->fin)->get(route('financeiro.exportar.baixar', ['formato' => 'pacote'] + $q));
        file_put_contents($tmp, $pac->getContent());
        $z = new ZipArchive();
        $z->open($tmp);
        $this->assertNotFalse($z->locateName('OFX/Banco_do_Brasil_2027-03.ofx'));
        $this->assertDatabaseHas('auditorias', ['evento' => 'exportou']);
    }

    public function test_contador_so_le_as_areas_liberadas_e_perde_acesso_no_prazo(): void
    {
        $cont = User::factory()->create(['name' => 'Contador', 'two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
        $cont->assignRole('contador');
        ContadorConfig::atual()->update(['areas' => ['lancamentos', 'exportar'], 'mostrar_nomes' => false]);

        $this->actingAs($cont)->get('/dashboard')->assertRedirect(route('contador.index'));
        $this->actingAs($cont)->get(route('contador.lancamentos'))->assertOk();
        $this->actingAs($cont)->get(route('contador.cobrancas'))->assertForbidden();
        $this->actingAs($cont)->get(route('contador.exportar', ['formato' => 'csv']))->assertOk();
        // não entra no financeiro de verdade (nem altera nada)
        $this->actingAs($cont)->get(route('financeiro.index'))->assertRedirect();
        $this->actingAs($cont)->get(route('cobrancas.index'))->assertRedirect();

        // nomes não aparecem: força na exportação mesmo pedindo
        $c = $this->criar();
        $this->actingAs($this->fin)->post(route('cobrancas.baixar', $c), ['pago_em' => now()->toDateString(), 'valor_pago' => 35, 'forma' => 'pix']);
        $this->actingAs($cont)->get(route('contador.exportar', ['formato' => 'csv', 'nomes' => 1, 'de' => now()->startOfMonth()->toDateString(), 'ate' => now()->endOfMonth()->toDateString()]))
            ->assertOk()->assertDontSee('JOAO BATISTA');

        $cont->forceFill(['acesso_expira_em' => now()->subDay()->toDateString()])->save();
        $this->actingAs($cont->fresh())->get(route('contador.lancamentos'))->assertRedirect(route('login'));

        // sem duas etapas, o contador não entra
        $cont2 = User::factory()->create();
        $cont2->assignRole('contador');
        $this->actingAs($cont2)->get(route('contador.index'))->assertRedirect();
    }

    public function test_configuracoes_salvam_com_auditoria(): void
    {
        $this->actingAs($this->fin)->get(route('cobrancas.config'))->assertOk()->assertSee('Mensalidade social');
        $this->actingAs($this->fin)->put(route('cobrancas.tipos.update', $this->mensalidade), ['nome' => 'Mensalidade social', 'valor' => 40, 'recorrencia' => 'mensal',
            'dia_vencimento' => 15, 'formas' => ['pix', 'boleto'], 'gera_mensalidade' => 1, 'ativo' => 1, 'multa_percentual' => 3])->assertSessionHasErrors('multa_percentual');
        $this->actingAs($this->fin)->put(route('cobrancas.tipos.update', $this->mensalidade), ['nome' => 'Mensalidade social', 'valor' => 40, 'recorrencia' => 'mensal',
            'dia_vencimento' => 15, 'formas' => ['pix', 'boleto'], 'gera_mensalidade' => 1, 'ativo' => 1, 'multa_percentual' => 2])->assertSessionHas('success');
        $this->assertSame('40.00', (string) $this->mensalidade->fresh()->valor);
        $this->actingAs($this->fin)->get(route('financeiro.contador.config'))->assertOk()->assertSee('O que o contador pode ver');
        $this->actingAs($this->fin)->withSession(['auth.password_confirmed_at' => time()])->post(route('financeiro.contador.salvar'), ['areas' => ['relatorios'], 'mostrar_nomes' => 0])->assertSessionHas('success');
        $this->assertSame(['relatorios'], ContadorConfig::atual()->areas);
    }
}
