<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\Cobranca;
use App\Models\CobrancaConfig;
use App\Models\Loja\Produto;
use App\Models\Loja\Venda;
use App\Models\User;
use App\Services\Cobranca\CobrancaService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Loja da ASPRA: brindes e artigos, estoque, balcão, Minha Página e cartão parcelado (25/12/2026) */
class LojaTest extends TestCase
{
    use RefreshDatabase;

    private Associado $a;
    private User $ua;
    private User $fin;
    private Produto $faca;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->a = Associado::forceCreate(['nome' => 'SUBTENENTE FULANO', 'cpf' => '52998224725']);
        $this->ua = User::factory()->create(['associado_id' => $this->a->id]);
        $this->ua->assignRole('associado');
        $this->fin = User::factory()->create();
        $this->fin->assignRole('financeiro');
        $this->fin->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $this->faca = Produto::create(['nome' => 'Faca personalizada ASPRA', 'categoria' => 'Cutelaria', 'preco' => 300, 'preco_publico' => 360,
            'estoque' => 5, 'parcelas_max' => 6, 'parcela_minima' => 50, 'na_loja' => true, 'ativo' => true]);
    }

    public function test_foto_do_produto_vai_para_o_bucket_de_midia_e_a_antiga_e_apagada_na_troca(): void
    {
        Storage::fake('midia');
        Storage::fake('public');
        $dados = ['nome' => 'Caneca', 'preco' => 30, 'parcelas_max' => 1, 'na_loja' => 1, 'ativo' => 1];

        $this->actingAs($this->fin)->post(route('loja.produtos.store'), $dados + ['foto' => UploadedFile::fake()->image('a.jpg')])->assertSessionHasNoErrors();
        $p = Produto::where('nome', 'Caneca')->firstOrFail();
        $antiga = $p->foto;
        Storage::disk('midia')->assertExists($antiga);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->get($p->fotoUrl())->assertOk();

        // Salvar sem foto mantém a atual; com foto nova, troca e apaga a antiga
        $this->put(route('loja.produtos.update', $p), $dados)->assertSessionHasNoErrors();
        $this->assertSame($antiga, $p->fresh()->foto);
        $this->put(route('loja.produtos.update', $p), $dados + ['foto' => UploadedFile::fake()->image('b.jpg')])->assertSessionHasNoErrors();
        Storage::disk('midia')->assertMissing($antiga)->assertExists($p->fresh()->foto);
    }

    public function test_balcao_dinheiro_baixa_estoque_e_ja_entra_paga_e_nao_associado_paga_preco_publico(): void
    {
        $this->actingAs($this->fin)->get(route('loja.nova', ['cpf' => '529.982.247-25']))->assertOk()->assertSee('SUBTENENTE FULANO');
        $this->actingAs($this->fin)->post(route('loja.vender'), ['associado_id' => $this->a->id, 'forma' => 'maquininha', 'parcelas' => 3,
            'itens' => [['produto_id' => $this->faca->id, 'quantidade' => 2, 'personalizacao' => 'Sgt Fulano']]])->assertRedirect();
        $v = Venda::firstOrFail();
        $this->assertSame('paga', $v->status);
        $this->assertSame(3, $v->parcelas);
        $this->assertEquals(600, $v->total);
        $this->assertSame(3, $this->faca->fresh()->estoque);
        $this->assertSame('Sgt Fulano', $v->itens->first()->personalizacao);
        $this->assertNull($v->cobranca_id);

        // Não associado: preço público e só no balcão
        $this->actingAs($this->fin)->post(route('loja.vender'), ['comprador_nome' => 'Visitante', 'forma' => 'pix', 'itens' => [['produto_id' => $this->faca->id, 'quantidade' => 1]]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'balcão'));
        $this->actingAs($this->fin)->post(route('loja.vender'), ['comprador_nome' => 'Visitante', 'forma' => 'dinheiro', 'itens' => [['produto_id' => $this->faca->id, 'quantidade' => 1]]]);
        $this->assertEquals(360, Venda::latest('id')->first()->total);

        // Estoque insuficiente e parcelas acima do permitido
        $this->actingAs($this->fin)->post(route('loja.vender'), ['associado_id' => $this->a->id, 'forma' => 'dinheiro', 'itens' => [['produto_id' => $this->faca->id, 'quantidade' => 9]]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Estoque insuficiente'));
        $this->actingAs($this->fin)->post(route('loja.vender'), ['associado_id' => $this->a->id, 'forma' => 'maquininha', 'parcelas' => 12, 'itens' => [['produto_id' => $this->faca->id, 'quantidade' => 1]]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'até 6x'));

        // Cancelar devolve ao estoque; entrega
        $this->actingAs($this->fin)->post(route('loja.entregar', $v))->assertSessionHas('success');
        $this->assertNotNull($v->fresh()->entregue_em);
        $this->actingAs($this->fin)->post(route('loja.cancelar', $v), ['motivo' => 'desistiu'])->assertSessionHas('success');
        $this->assertSame(4, $this->faca->fresh()->estoque);
        $this->actingAs($this->fin)->get(route('loja.index'))->assertOk()->assertSee($v->numero);
    }

    public function test_associado_compra_na_minha_pagina_em_6x_no_cartao_pelo_asaas_e_venda_fica_paga_ao_pagar(): void
    {
        CobrancaConfig::atual()->update(['provedor' => 'asaas']);
        config(['services.asaas.chave' => 'x', 'services.asaas.key' => 'x']);
        Http::fake([
            '*/customers*' => Http::response(['data' => [], 'id' => 'cus_1']),
            '*/payments' => Http::response(['id' => 'pay_1', 'invoiceUrl' => 'https://asaas.test/i/pay_1']),
            '*' => Http::response([]),
        ]);

        $this->actingAs($this->ua)->get(route('minha-area.loja'))->assertOk()->assertSee('Faca personalizada ASPRA')->assertSee('6x de R$ 50,00');
        $this->actingAs($this->ua)->post(route('minha-area.loja.comprar', $this->faca), ['quantidade' => 1, 'forma' => 'cartao', 'parcelas' => 6, 'personalizacao' => 'Fulano'])
            ->assertRedirect();
        $v = Venda::firstOrFail();
        $c = Cobranca::findOrFail($v->cobranca_id);
        $this->assertSame('loja', $v->origem);
        $this->assertSame(6, $c->parcelas);
        $this->assertSame($v->id, $c->venda_id);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/payments') && $r['billingType'] === 'CREDIT_CARD' && $r['installmentCount'] === 6 && (float) $r['totalValue'] === 300.0);
        $this->actingAs($this->ua)->get(route('minhas-cobrancas.show', $c))->assertOk()->assertSee('6x');

        app(CobrancaService::class)->baixar($c, ['forma' => 'cartao'], null, 'provedor');
        $this->assertSame('paga', $v->fresh()->status);
        $this->assertDatabaseHas('pagamentos', ['associado_id' => $this->a->id, 'numero_documento' => $c->numero]);
    }

    public function test_sem_banco_integrado_cartao_nao_aparece_e_associado_cancela_pedido_pendente(): void
    {
        CobrancaConfig::atual()->update(['provedor' => 'manual', 'pix_chave' => 'aspra@exemplo.com', 'pix_recebedor' => 'ASPRA', 'pix_cidade' => 'NATAL']);
        $this->actingAs($this->ua)->get(route('minha-area.loja'))->assertOk()->assertDontSee('Cartão de crédito');
        $this->actingAs($this->ua)->post(route('minha-area.loja.comprar', $this->faca), ['quantidade' => 1, 'forma' => 'cartao', 'parcelas' => 2])
            ->assertSessionHas('error');
        $this->actingAs($this->ua)->post(route('minha-area.loja.comprar', $this->faca), ['quantidade' => 2, 'forma' => 'pix'])->assertRedirect();
        $v = Venda::firstOrFail();
        $this->assertSame(3, $this->faca->fresh()->estoque);
        $this->actingAs($this->ua)->post(route('minha-area.loja.cancelar', $v))->assertSessionHas('success');
        $this->assertSame('cancelada', $v->fresh()->status);
        $this->assertSame('cancelada', $v->cobranca->fresh()->status);
        $this->assertSame(5, $this->faca->fresh()->estoque);

        // Associado não entra na loja da equipe
        $this->actingAs($this->ua)->get(route('loja.index'))->assertRedirect();
    }
}
