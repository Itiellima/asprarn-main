<?php

namespace Tests\Feature;

use App\Models\FinanceiroCartao;
use App\Models\FinanceiroContaBancaria;
use App\Models\FinanceiroFatura;
use App\Models\FinanceiroFormaPagamento;
use App\Models\FinanceiroLancamento;
use App\Models\User;
use App\Services\Financeiro\CartaoService;
use App\Services\Financeiro\LancamentoService;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Formas de pagamento das contas e cartão de crédito com fatura */
class CartoesEFormasDePagamentoTest extends TestCase
{
    use RefreshDatabase;

    private User $tesoureiro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->tesoureiro = User::factory()->create(['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
        $this->tesoureiro->assignRole('financeiro');
    }

    private function cartao(int $fecha = 10, int $vence = 20): FinanceiroCartao
    {
        return FinanceiroCartao::create(['nome' => 'Cartão Tesouraria', 'final' => '1234', 'dia_fechamento' => $fecha, 'dia_vencimento' => $vence, 'limite' => 5000, 'ativo' => true]);
    }

    public function test_formas_de_pagamento_vem_cadastradas_e_podem_ser_incluidas(): void
    {
        // As mesmas da planilha da tesouraria, separadas em entradas e saídas
        $this->assertSame(17, FinanceiroFormaPagamento::count());
        $saidas = FinanceiroFormaPagamento::ativas('despesa')->pluck('nome');
        $this->assertTrue($saidas->contains('Cartão de débito VISA SICOOB') && $saidas->contains('Pix - Pagamento') && !$saidas->contains('Pix - Mensalidade'));
        $this->assertTrue(FinanceiroFormaPagamento::ativas('receita')->pluck('nome')->contains('Mensalidade - Consignações'));

        $this->actingAs($this->tesoureiro)->post(route('financeiro.formas.store'), ['nome' => 'Vale-transporte', 'uso' => 'saida'])->assertSessionHas('success');
        $this->assertTrue(FinanceiroFormaPagamento::where('nome', 'Vale-transporte')->exists());
        $this->actingAs($this->tesoureiro)->get(route('financeiro.formas.index'))->assertOk()->assertSee('Débito em conta');
    }

    public function test_cadastro_de_conta_bancaria_nova_e_caixa_funcionam(): void
    {
        $this->actingAs($this->tesoureiro)->post(route('financeiro.contas_bancarias.store'), ['nome' => 'BB Movimento', 'tipo' => 'conta_bancaria', 'banco' => 1, 'agencia' => '1234', 'conta' => '5678-9']);
        $this->actingAs($this->tesoureiro)->post(route('financeiro.contas_bancarias.store'), ['nome' => 'Caixa da sede', 'tipo' => 'caixa']);
        $this->assertEqualsCanonicalizing(['conta_bancaria', 'caixa'], FinanceiroContaBancaria::pluck('tipo')->all());
    }

    public function test_compra_parcelada_cai_nas_faturas_certas(): void
    {
        $cartao = $this->cartao(10, 20);
        $parcelas = app(CartaoService::class)->registrarCompra($cartao, ['valor' => 100, 'data_lancamento' => '2026-03-12', 'parcelas' => 3, 'descricao' => 'Notebook']);

        $this->assertSame(['33.33', '33.33', '33.34'], $parcelas->pluck('valor')->map(fn ($v) => (string) $v)->all());
        $this->assertSame(['2026-04-20', '2026-05-20', '2026-06-20'], $parcelas->map(fn ($l) => $l->fatura->vencimento->toDateString())->all());
        $this->assertSame('Notebook (2/3)', $parcelas[1]->descricao);

        // Compra antes do fechamento cai na fatura do mesmo ciclo
        $avista = app(CartaoService::class)->registrarCompra($cartao, ['valor' => 50, 'data_lancamento' => '2026-03-05'])->first();
        $this->assertSame('2026-03-20', $avista->fatura->vencimento->toDateString());

        // Vencimento antes do dia do fechamento: vence no mês seguinte
        $outro = $this->cartao(25, 5);
        $l = app(CartaoService::class)->registrarCompra($outro, ['valor' => 10, 'data_lancamento' => '2026-03-10'])->first();
        $this->assertSame('2026-03-25', $l->fatura->fechamento->toDateString());
        $this->assertSame('2026-04-05', $l->fatura->vencimento->toDateString());
    }

    public function test_tela_de_contas_a_pagar_lanca_compra_no_cartao(): void
    {
        $cartao = $this->cartao();
        $credito = FinanceiroFormaPagamento::where('codigo', 'cartao_credito')->value('id');

        $this->actingAs($this->tesoureiro)->post(route('contas-a-pagar.store'), [
            'valor' => 300, 'data_lancamento' => '2026-03-01', 'descricao' => 'Cadeiras', 'forma_pagamento_id' => $credito, 'cartao_id' => $cartao->id, 'parcelas' => 3,
        ])->assertSessionHas('success');
        $this->assertSame(3, FinanceiroLancamento::where('cartao_id', $cartao->id)->count());

        // Sem cartão escolhido, não passa
        $this->actingAs($this->tesoureiro)->post(route('contas-a-pagar.store'), [
            'valor' => 10, 'data_lancamento' => '2026-03-01', 'forma_pagamento_id' => $credito,
        ])->assertSessionHasErrors('cartao_id');

        // Pix: lançamento comum com a forma registrada
        $pix = FinanceiroFormaPagamento::where('codigo', 'pix_pagamento')->value('id');
        $this->actingAs($this->tesoureiro)->post(route('contas-a-pagar.store'), ['valor' => 80, 'data_lancamento' => '2026-03-01', 'forma_pagamento_id' => $pix])->assertSessionHas('success');
        $this->assertTrue(FinanceiroLancamento::where('forma_pagamento_id', $pix)->whereNull('fatura_id')->exists());
    }

    public function test_compra_no_cartao_se_paga_pela_fatura(): void
    {
        $cartao = $this->cartao();
        $conta = FinanceiroContaBancaria::create(['nome' => 'BB', 'tipo' => 'conta_bancaria', 'banco' => '1']);
        $parcela = app(CartaoService::class)->registrarCompra($cartao, ['valor' => 90, 'data_lancamento' => '2026-03-05', 'parcelas' => 1])->first();

        $this->expectExceptionObject(new DomainException('Esta despesa é uma compra no cartão de crédito: ela é paga pela fatura (Financeiro → Cartões de crédito).'));
        try {
            app(LancamentoService::class)->pagar($parcela, '2026-03-20');
        } finally {
            $fatura = $parcela->fatura;
            $this->actingAs($this->tesoureiro)->post(route('financeiro.cartoes.pagar', $fatura), ['data_pagamento' => '2026-03-20', 'conta_id' => $conta->id])->assertSessionHas('success');
            $parcela->refresh();
            $this->assertSame('pago', $parcela->situacao);
            $this->assertSame('2026-03-20', $parcela->data_pagamento->toDateString());
            $this->assertSame($conta->id, $parcela->conta_id);
            $this->assertSame(FinanceiroFatura::PAGA, $fatura->fresh()->status);
            $this->actingAs($this->tesoureiro)->get(route('financeiro.cartoes.fatura', $fatura))->assertOk()->assertSee('Fatura paga em 20/03/2026');
        }
    }

    public function test_excluir_compra_tira_todas_as_parcelas_e_compra_em_fatura_paga_nao_entra(): void
    {
        $cartao = $this->cartao();
        $parcelas = app(CartaoService::class)->registrarCompra($cartao, ['valor' => 120, 'data_lancamento' => '2026-03-05', 'parcelas' => 4]);
        app(LancamentoService::class)->excluir($parcelas[2]);
        $this->assertSame(0, FinanceiroLancamento::where('cartao_id', $cartao->id)->count());

        $l = app(CartaoService::class)->registrarCompra($cartao, ['valor' => 10, 'data_lancamento' => '2026-03-05'])->first();
        app(CartaoService::class)->pagarFatura($l->fatura, '2026-03-20', null);
        $this->expectException(DomainException::class);
        app(CartaoService::class)->registrarCompra($cartao, ['valor' => 10, 'data_lancamento' => '2026-03-06']);
    }

    public function test_cartao_guarda_so_os_4_ultimos_digitos(): void
    {
        $this->actingAs($this->tesoureiro)->post(route('financeiro.cartoes.store'), ['nome' => 'X', 'final' => '4111111111111111', 'dia_fechamento' => 10, 'dia_vencimento' => 20])
            ->assertSessionHasErrors('final');
        $this->assertSame(0, FinanceiroCartao::count());
    }
}
