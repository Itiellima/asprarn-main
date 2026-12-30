<?php

namespace Tests\Feature;

use App\Models\FinanceiroCategoria;
use App\Models\FinanceiroContaBancaria;
use App\Models\FinanceiroLancamento;
use App\Models\User;
use App\Support\PlanilhaXlsx;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Financeiro → Exportar / importar: planilha de lançamentos com avisos na prévia (30/12/2026) */
class ImportarLancamentosTest extends TestCase
{
    use RefreshDatabase;

    private FinanceiroContaBancaria $conta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $fin = User::factory()->create();
        $fin->assignRole('financeiro');
        $this->actingAs($fin);
        $this->conta = FinanceiroContaBancaria::create(['nome' => 'Banco São João', 'tipo' => 'corrente', 'banco' => '001', 'agencia' => '1', 'conta' => '1']);
    }

    private function ler(string $linhas, string $cabecalho = 'Data;Descrição;Valor;Tipo;Categoria;Conta;Situação'): array
    {
        $this->post(route('financeiro.importar-planilha.ler'), ['arquivo' => UploadedFile::fake()->createWithContent('l.csv', "{$cabecalho}\n{$linhas}")])
            ->assertSessionHas('previa_planilha');

        return Cache::get(session('previa_planilha'));
    }

    private function gravar(array $indices, array $extra = [])
    {
        return $this->post(route('financeiro.importar-planilha.gravar'), ['chave' => session('previa_planilha'), 'linhas' => array_map('strval', $indices)] + $extra);
    }

    public function test_repetidos_vem_desmarcados_e_parecidos_so_avisam(): void
    {
        $csv = "06/11/2026;Aluguel;-200,00;;;;\n06/11/2026;Tarifa;-10,00;;;;\n";
        $this->ler($csv);
        $this->gravar([0, 1])->assertRedirect(route('lancamentos.index'));

        // De novo, com uma segunda tarifa igual no mesmo dia e uma linha só com a descrição diferente
        $p = $this->ler("06/11/2026;ALUGUEL ;-200,00;;;;\n06/11/2026;Tarifa;-10,00;;;;\n06/11/2026;Tarifa;-10,00;;;;\n");
        $this->assertSame([true, true, false], array_column($p['linhas'], 'repetido'));
        $this->assertStringContainsString('igual à linha 3', implode($p['linhas'][2]['avisos']));
        $this->get(route('financeiro.exportar.index'))->assertOk()->assertSee('2 já estão no sistema e vieram desmarcados');

        $p = $this->ler("06/11/2026;Aluguel Nova Cruz;-200,00;;;;\n");
        $this->assertFalse($p['linhas'][0]['repetido']);
        $this->assertStringContainsString('parecido com o lançamento', implode($p['linhas'][0]['avisos']));

        // Cancelado não conta
        FinanceiroLancamento::query()->update(['situacao' => 'cancelado']);
        $this->assertSame([], $this->ler("06/11/2026;Aluguel;-200,00;;;;\n")['linhas'][0]['avisos']);
    }

    public function test_linhas_ignoradas_aparecem_com_o_numero_e_o_motivo(): void
    {
        $p = $this->ler("06/11/2026;Boa;-1,00;;;;\n\n31/02/2026;Data ruim;-5,00;;;;\n07/11/2026;Sem valor;abc;;;;\n08/11/2026;Zero;0,00;;;;\n09/11/2026;Cancelada;-3,00;;;;cancelado\n");
        $this->assertCount(1, $p['linhas']);
        $this->assertSame([[4, 'data vazia ou inválida'], [5, 'valor vazio ou inválido'], [6, 'valor zero'], [7, 'lançamento cancelado']],
            array_map(fn ($g) => [$g['linha'], $g['motivo']], $p['ignoradas']));
        $this->get(route('financeiro.exportar.index'))->assertSee('4 linha(s) da planilha não serão importadas')->assertSee('Data ruim');
    }

    public function test_situacoes_e_valores_escritos_de_outros_jeitos(): void
    {
        $p = $this->ler(implode("\n", array_map(fn ($s) => "6/11/2026;Conta {$s};1.234;despesa;;;{$s}", ['a pagar', 'Em aberto', 'pendente', 'Não pago', 'Pago', '', 'talvez'])));
        $this->assertSame(['pendente', 'pendente', 'pendente', 'pendente', 'pago', 'pago', 'pago'], array_column($p['linhas'], 'situacao'));
        $this->assertStringContainsString('não reconhecida', implode($p['linhas'][6]['avisos']));
        $this->assertSame(1234.0, (float) $p['linhas'][0]['valor']);
        $this->assertSame('2026-11-06', $p['linhas'][0]['data']);
    }

    public function test_conta_e_categoria_sem_acento_sao_achadas_e_a_que_falta_avisa(): void
    {
        $cat = FinanceiroCategoria::firstOrCreate(['nome' => 'Vale Transporte/Combustível', 'tipo' => 'despesa']);
        $outra = FinanceiroContaBancaria::create(['nome' => 'Caixa', 'tipo' => 'corrente', 'banco' => '104', 'agencia' => '1', 'conta' => '2']);
        $p = $this->ler("06/11/2026;Passagem;-10,00;;vale transporte/combustivel;banco sao joao;\n06/11/2026;Outra;-20,00;;Categoria Inédita;Banco X;\n");
        $this->assertSame([], $p['linhas'][0]['avisos']);
        $this->assertSame(['conta "Banco X" não encontrada', 'categoria nova: será criada'], $p['linhas'][1]['avisos']);
        $this->get(route('financeiro.exportar.index'))->assertSee('Conta para as 1 linha(s) sem conta');

        $this->ler("06/11/2026;Passagem;-10,00;;vale transporte/combustivel;banco sao joao;\n06/11/2026;Outra;-20,00;;Categoria Inédita;Banco X;\n");
        $this->gravar([0, 1], ['conta_padrao' => $outra->id])->assertSessionHas('success');
        $this->assertDatabaseHas('financeiro_lancamentos', ['descricao' => 'Passagem', 'conta_id' => $this->conta->id, 'categoria_id' => $cat->id]);
        $this->assertDatabaseHas('financeiro_lancamentos', ['descricao' => 'Outra', 'conta_id' => $outra->id, 'categoria_nome' => 'Categoria Inédita']);
    }

    public function test_excel_mostra_o_numero_certo_da_linha(): void
    {
        $xlsx = app(PlanilhaXlsx::class)->gerar(['Lançamentos' => [['Data', 'Descrição', 'Valor'], [['06/11/2026', 'Boa', -5.5], ['', 'Sem data', -1], ['07/11/2026', 'Outra', 10]]]]);
        $this->post(route('financeiro.importar-planilha.ler'), ['arquivo' => UploadedFile::fake()->createWithContent('l.xlsx', $xlsx)]);
        $p = Cache::get(session('previa_planilha'));
        $this->assertSame([2, 4], array_column($p['linhas'], 'linha'));
        $this->assertSame(['despesa', 'receita'], array_column($p['linhas'], 'tipo'));
        $this->assertSame(3, $p['ignoradas'][0]['linha']);
    }

    public function test_modelo_para_baixar_vem_vazio_com_as_colunas_e_listas(): void
    {
        $this->get(route('financeiro.exportar.index'))->assertOk()->assertSee('Baixar modelo');
        $r = $this->get(route('financeiro.importar-planilha.modelo'))->assertOk();
        $this->assertStringContainsString('ASPRA_modelo_importar_lancamentos.xlsx', $r->headers->get('Content-Disposition'));

        $tmp = tempnam(sys_get_temp_dir(), 'm');
        file_put_contents($tmp, $r->getContent());
        $zip = new \ZipArchive();
        $zip->open($tmp);
        $aba = $zip->getFromName('xl/worksheets/sheet1.xml');
        $listas = $zip->getFromName('xl/worksheets/sheet4.xml');
        foreach (range(1, 4) as $n) {
            $this->assertNotFalse(simplexml_load_string($zip->getFromName("xl/worksheets/sheet{$n}.xml")));
        }
        $zip->close();
        @unlink($tmp);
        $this->assertSame(4, substr_count($aba, '<dataValidation '));
        $this->assertStringContainsString('Banco São João', $listas);
        $this->assertStringContainsString('Tarifas Bancárias', $listas);

        // Enviado sem preencher: o exemplo não é importado
        $this->post(route('financeiro.importar-planilha.ler'), ['arquivo' => UploadedFile::fake()->createWithContent('m.xlsx', $r->getContent())])
            ->assertSessionHas('error', 'Nenhuma linha com data e valor válidos.');

        $moderador = User::factory()->create();
        $moderador->assignRole('moderador');
        $this->actingAs($moderador)->get(route('financeiro.importar-planilha.modelo'))->assertRedirect(route('index'));
    }

    public function test_planilha_grande_demais_pede_para_dividir(): void
    {
        $csv = "Data;Descrição;Valor\n" . str_repeat("06/11/2026;X;-1,00\n", 801);
        $this->post(route('financeiro.importar-planilha.ler'), ['arquivo' => UploadedFile::fake()->createWithContent('l.csv', $csv)])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Divida em arquivos'));
    }
}
