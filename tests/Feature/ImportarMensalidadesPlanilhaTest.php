<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\FinanceiroLancamento;
use App\Models\Pagamento;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PlanilhaFake;
use Tests\TestCase;

class ImportarMensalidadesPlanilhaTest extends TestCase
{
    use RefreshDatabase;

    private User $tesoureiro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->tesoureiro = User::factory()->create();
        $this->tesoureiro->assignRole('financeiro');
    }

    /** Mesmo formato da aba "Base de Dados" da planilha atual: títulos em cima, datas como número do Excel */
    private function planilha(array $lancamentos)
    {
        $linhas = [['Planilha de Gestão e Controle Financeiro'], ['Lançamentos (Registros)'],
            [null, 'Categoria', 'Data', 'Mês', 'Ano', 'Sub Categoria', 'Forma de Pagamento', 'Valor', 'Informações Adicionais']];
        foreach ($lancamentos as [$cat, $serial, $sub, $forma, $valor, $info]) {
            $linhas[] = [null, $cat, $serial, 11, 2026, $sub, $forma, $valor, $info];
        }

        return PlanilhaFake::xlsx($linhas, 'controle-financeiro.xlsm', [[['Outra aba']]]);
    }

    public function test_le_so_mensalidades_por_pix_e_sugere_o_associado(): void
    {
        Associado::forceCreate(['nome' => 'José Ribamar da Silva', 'cpf' => '11111111111']);
        Associado::forceCreate(['nome' => 'Maria Helena Costa', 'cpf' => '22222222222']);
        Associado::forceCreate(['nome' => 'Maria Helena Souza', 'cpf' => '33333333333']);
        Associado::forceCreate(['nome' => 'Beltrano Augusto Teste', 'cpf' => '44444444444']);

        $arquivo = $this->planilha([
            ['Receita', 46356, 'Mensalidade social - PIX', 'Pix - Mensalidade', 86.3, 'JOSE RIBAMAR DA SILVA'],  // igual
            ['Receita', 46335, 'Mensalidade social - PIX', 'Pix - Mensalidade', 72.3, 'BELTRANO A T'],               // abreviado
            ['Receita', 46330, 'Mensalidade social - PIX', 'Pix - Mensalidade', 86.3, 'MARIA HELENA'],           // dois possíveis
            ['Receita', 46329, 'Mensalidade social - PIX', 'Pix - Mensalidade', 86.3, 'JOSE RIBAMAR SILVA-CE'],  // sigla no fim
            ['Receita', 46328, 'Mensalidade social - PIX', 'Pix - Mensalidade', 86.3, 'FULANO DESCONHECIDO'],
            ['Receita', 46327, 'Mensalidade - Consignações', 'Mensalidade - Consignações', 36892.92, 'SEARH - PM'],
            ['Gastos', 46326, 'Tarifas Bancárias', 'Descontos', -4.95, 'Tarifa Pix'],
        ]);

        $resp = $this->actingAs($this->tesoureiro)->post('/importar-planilha-mensalidades/ler', ['arquivo' => $arquivo])->assertOk();
        $linhas = $resp->viewData('linhas');
        $porNome = collect($linhas)->keyBy('nome');

        $this->assertCount(5, $linhas);
        $this->assertSame('exato', $porNome['JOSE RIBAMAR DA SILVA']['situacao']);
        $this->assertSame('provavel', $porNome['BELTRANO A T']['situacao']);
        $this->assertSame('varios', $porNome['MARIA HELENA']['situacao']);
        $this->assertCount(2, $porNome['MARIA HELENA']['candidatos']);
        $this->assertSame('provavel', $porNome['JOSE RIBAMAR SILVA-CE']['situacao']);
        $this->assertSame('nao_encontrado', $porNome['FULANO DESCONHECIDO']['situacao']);
        $this->assertSame(['consignacoes' => 1, 'outras' => 1], $resp->viewData('ignoradas'));
        $this->assertSame('2026-11-30', $porNome['JOSE RIBAMAR DA SILVA']['data']);

        // Nada gravado ainda
        $this->assertSame(0, Pagamento::count());
    }

    public function test_grava_o_conferido_como_historico_sem_lancar_no_financeiro(): void
    {
        config(['financeiro.inicio' => '2027-01-01']);
        $jose = Associado::forceCreate(['nome' => 'José Ribamar da Silva', 'cpf' => '11111111111']);
        $maria = Associado::forceCreate(['nome' => 'Maria Helena Costa', 'cpf' => '22222222222']);
        Associado::forceCreate(['nome' => 'Maria Helena Souza', 'cpf' => '33333333333']);
        $fulano = Associado::forceCreate(['nome' => 'Fulano Beltrano', 'cpf' => '55555555555']);

        $arquivo = $this->planilha([
            ['Receita', 46356, 'Mensalidade social - PIX', 'Pix - Mensalidade', 86.3, 'JOSE RIBAMAR DA SILVA'],
            ['Receita', 46330, 'Mensalidade social - PIX', 'Pix - Mensalidade', 86.3, 'MARIA HELENA'],
            ['Receita', 46329, 'Mensalidade social - PIX', 'Pix - Mensalidade', 72.3, 'BELTRANO'],
            ['Receita', 46328, 'Mensalidade social - PIX', 'Pix - Mensalidade', 72.3, 'NINGUEM'],
        ]);
        $resp = $this->actingAs($this->tesoureiro)->post('/importar-planilha-mensalidades/ler', ['arquivo' => $arquivo]);
        $lote = $resp->viewData('lote');
        $linhas = $resp->viewData('linhas');
        $i = fn ($nome) => collect($linhas)->search(fn ($l) => $l['nome'] === $nome);

        $this->actingAs($this->tesoureiro)->post('/importar-planilha-mensalidades/gravar', [
            'lote' => $lote,
            'associado' => [$i('JOSE RIBAMAR DA SILVA') => $jose->id, $i('MARIA HELENA') => $maria->id],
            'cpf' => [$i('BELTRANO') => '555.555.555-55'],
            'mes' => [$i('JOSE RIBAMAR DA SILVA') => '2026-10'], // pagou em novembro a mensalidade de outubro
        ])->assertSessionHas('success', fn ($m) => str_contains($m, '3 mensalidade(s)') && str_contains($m, '1 linha(s) sem associado'));

        $pj = Pagamento::where('associado_id', $jose->id)->first();
        $this->assertSame('2026-10-01', $pj->mes_referencia->toDateString());
        $this->assertSame('pix', $pj->metodo_pagamento);
        $this->assertTrue($pj->historico());
        $this->assertTrue(Pagamento::where('associado_id', $fulano->id)->exists());
        $this->assertSame(0, FinanceiroLancamento::count()); // 2026 não entra no financeiro

        // Importar de novo não duplica
        $resp = $this->actingAs($this->tesoureiro)->post('/importar-planilha-mensalidades/ler', ['arquivo' => $this->planilha([
            ['Receita', 46330, 'Mensalidade social - PIX', 'Pix - Mensalidade', 86.3, 'MARIA HELENA'],
        ])]);
        $this->actingAs($this->tesoureiro)->post('/importar-planilha-mensalidades/gravar', ['lote' => $resp->viewData('lote'), 'associado' => [0 => $maria->id]])
            ->assertSessionHas('success', fn ($m) => str_contains($m, '1 já estavam registradas'));
        $this->assertSame(3, Pagamento::count());
    }

    public function test_no_dia_31_grava_no_mes_da_mensalidade(): void
    {
        $this->travelTo('2026-12-31 10:00:00');
        $maria = Associado::forceCreate(['nome' => 'Maria Helena Costa', 'cpf' => '22222222222']);
        $resp = $this->actingAs($this->tesoureiro)->post('/importar-planilha-mensalidades/ler', ['arquivo' => $this->planilha([
            ['Receita', 46330, 'Mensalidade social - PIX', 'Pix - Mensalidade', 86.3, 'MARIA HELENA'], // novembro
        ])]);
        $this->actingAs($this->tesoureiro)->post('/importar-planilha-mensalidades/gravar', ['lote' => $resp->viewData('lote'), 'associado' => [0 => $maria->id]]);

        $this->assertSame('2026-11-01', Pagamento::where('associado_id', $maria->id)->firstOrFail()->mes_referencia->toDateString());
    }

    public function test_depois_do_inicio_o_pagamento_entra_no_financeiro(): void
    {
        config(['financeiro.inicio' => '2027-01-01']);
        $a = Associado::forceCreate(['nome' => 'X', 'cpf' => '66666666666']);
        Pagamento::create(['associado_id' => $a->id, 'valor' => 86.3, 'mes_referencia' => '2027-01-01', 'data_pagamento' => '2027-01-10',
            'metodo_pagamento' => 'pix', 'tipo' => 'mensalidade', 'status' => 'pago']);
        $this->assertSame(1, FinanceiroLancamento::count());
    }

    public function test_conferencia_expirada_e_acesso(): void
    {
        $this->actingAs($this->tesoureiro)->post('/importar-planilha-mensalidades/gravar', ['lote' => 'nao-existe'])
            ->assertRedirect(route('importar-planilha.index'))->assertSessionHas('error');
        $this->actingAs($this->tesoureiro)->get('/importar-planilha-mensalidades')->assertOk();

        $assoc = User::factory()->create();
        $assoc->assignRole('associado');
        $this->assertContains($this->actingAs($assoc)->get('/importar-planilha-mensalidades')->status(), [302, 403]);
    }
}
