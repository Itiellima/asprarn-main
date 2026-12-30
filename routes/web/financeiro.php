<?php

use App\Http\Controllers\Financeiro\CategoriaController;
use App\Http\Controllers\Financeiro\ContasBancariasController;
use App\Http\Controllers\Financeiro\ContasController;
use App\Http\Controllers\Financeiro\ExtratoController;
use App\Http\Controllers\Financeiro\FinanceiroController;
use App\Http\Controllers\Financeiro\FolhaConsignacaoController;
use App\Http\Controllers\Financeiro\ImportarPagamentosController;
use App\Http\Controllers\Financeiro\LancamentosController;
use App\Http\Controllers\Financeiro\PagamentosController;
use App\Http\Controllers\Financeiro\PlanosController;
use App\Http\Controllers\Financeiro\RelatoriosFinanceirosController;
use Illuminate\Support\Facades\Route;

// Financeiro da associação: admin ou perfil financeiro
// Financeiro da associação: Diretoria Financeira e as duas Presidências (níveis de acesso, 25/12/2026)
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|financeiro'])->group(function () {

    //////////////////////////////// ********* MENSALIDADES DOS ASSOCIADOS ********* \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\
    Route::get('/importar-pagamentos', [ImportarPagamentosController::class, 'index'])->name('importar-pagamentos.index');
    Route::post('/importar-pagamentos/read-archive', [ImportarPagamentosController::class, 'ler'])->name('importar-pagamentos.readArchive');
    Route::post('/importar-pagamentos/processar', [ImportarPagamentosController::class, 'processar'])->name('importar-pagamentos.processar');

    // Mensalidades por Pix da planilha financeira antiga (só para saber quem pagou)
    Route::get('/importar-planilha-mensalidades', [\App\Http\Controllers\Financeiro\ImportarMensalidadesPlanilhaController::class, 'index'])->name('importar-planilha.index');
    Route::post('/importar-planilha-mensalidades/ler', [\App\Http\Controllers\Financeiro\ImportarMensalidadesPlanilhaController::class, 'ler'])->name('importar-planilha.ler');
    Route::post('/importar-planilha-mensalidades/gravar', [\App\Http\Controllers\Financeiro\ImportarMensalidadesPlanilhaController::class, 'gravar'])->name('importar-planilha.gravar');

    Route::get('/pagamentos/index', [PagamentosController::class, 'index'])->name('pagamentos.index');
    Route::get('/pagamentos/show/{associadoId}', [PagamentosController::class, 'show'])->name('pagamentos.show');
    Route::get('/pagamentos/edit/{pagamentoId}', [PagamentosController::class, 'edit'])->name('pagamentos.edit');
    Route::put('/pagamentos/update/{pagamentoId}', [PagamentosController::class, 'update'])->name('pagamentos.update');
    Route::get('/pagamentos/create/{associadoId}', [PagamentosController::class, 'create'])->name('pagamentos.create');
    Route::post('/pagamentos/store/{associadoId}', [PagamentosController::class, 'store'])->name('pagamentos.store');
    Route::delete('/pagamentos/destroy/{pagamentoId}', [PagamentosController::class, 'destroy'])->name('pagamentos.destroy');

    //////////////////////////////// ********* FOLHA DE CONSIGNAÇÕES (GOVERNO DO RN) ********* \\\\\\\\\\\\\\\\\\\
    Route::get('/folhas', [FolhaConsignacaoController::class, 'index'])->name('folhas.index');
    Route::get('/folhas/importar', [FolhaConsignacaoController::class, 'create'])->name('folhas.create');
    Route::post('/folhas', [FolhaConsignacaoController::class, 'store'])->name('folhas.store');
    Route::get('/folhas/{folha}', [FolhaConsignacaoController::class, 'show'])->whereNumber('folha')->name('folhas.show');
    Route::post('/folhas/{folha}/confirmar', [FolhaConsignacaoController::class, 'confirmar'])->name('folhas.confirmar');
    Route::delete('/folhas/{folha}', [FolhaConsignacaoController::class, 'destroy'])->name('folhas.destroy');

    //////////////////////////////// ********* PLANOS ********* \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\
    Route::get('/planos/index', [PlanosController::class, 'index'])->name('planos.index');
    Route::get('/planos/associados', [\App\Http\Controllers\Financeiro\PlanosAssociadosController::class, 'index'])->name('planos.associados.index');
    Route::get('/planos/associados/{id}', [\App\Http\Controllers\Financeiro\PlanosAssociadosController::class, 'show'])->whereNumber('id')->name('planos.associados.show');
    Route::get('/planos/create', [PlanosController::class, 'create'])->name('planos.create');
    Route::post('/planos/store', [PlanosController::class, 'store'])->name('planos.store');
    Route::delete('/planos/destroy/{id}', [PlanosController::class, 'destroy'])->name('planos.destroy');
    Route::get('/planos/edit/{id}', [PlanosController::class, 'edit'])->name('planos.edit');
    Route::put('/planos/update/{id}', [PlanosController::class, 'update'])->name('planos.update');

    //////////////////////////////// ********* GESTÃO FINANCEIRA ********* \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\

    Route::get('/financeiro', [FinanceiroController::class, 'index'])->name('financeiro.index');

    Route::get('/financeiro/categoria/index', [CategoriaController::class, 'categoria'])->name('financeiro.categoria.index');
    Route::get('/financeiro/categoria/create', [CategoriaController::class, 'createCategoria'])->name('financeiro.categoria.create');
    Route::post('/financeiro/categoria/criar', [CategoriaController::class, 'criarCategoria'])->name('financeiro.categoria.criar');
    Route::get('/financeiro/categoria/edit/{id}', [CategoriaController::class, 'editarCategoria'])->name('financeiro.categoria.editar');
    Route::put('/financeiro/categoria/editar/{id}', [CategoriaController::class, 'updateCategoria'])->name('financeiro.categoria.update');
    Route::delete('/financeiro/categoria/excluir/{id}', [CategoriaController::class, 'excluirCategoria'])->name('financeiro.categoria.excluir');

    Route::get('/financeiro/contas-bancarias/index', [ContasBancariasController::class, 'index'])->name('financeiro.contas_bancarias.index');
    Route::get('/financeiro/contas-bancarias/create', [ContasBancariasController::class, 'create'])->name('financeiro.contas_bancarias.create');
    Route::post('/financeiro/contas-bancarias/store', [ContasBancariasController::class, 'store'])->name('financeiro.contas_bancarias.store');
    Route::get('/financeiro/contas-bancarias/edit/{id}', [ContasBancariasController::class, 'edit'])->name('financeiro.contas_bancarias.edit');
    Route::put('/financeiro/contas-bancarias/update/{id}', [ContasBancariasController::class, 'update'])->name('financeiro.contas_bancarias.update');
    Route::delete('/financeiro/contas-bancarias/destroy/{id}', [ContasBancariasController::class, 'destroy'])->name('financeiro.contas_bancarias.destroy');

    // Contas a pagar (despesas) e a receber (receitas): mesmo controller, o tipo vem da rota
    foreach (['contas-a-pagar' => 'despesa', 'contas-a-receber' => 'receita'] as $prefixo => $tipo) {
        $acaoPagar = $tipo === 'despesa' ? 'pagar' : 'receber';
        $acaoCancelar = $tipo === 'despesa' ? 'cancelar-pagamento' : 'cancelar-recebimento';

        Route::prefix("financeiro/{$prefixo}")->group(function () use ($prefixo, $tipo, $acaoPagar, $acaoCancelar) {
            Route::get('/', [ContasController::class, 'index'])->defaults('tipo', $tipo)->name("{$prefixo}.index");
            Route::get('/create', [ContasController::class, 'create'])->defaults('tipo', $tipo)->name("{$prefixo}.create");
            Route::post('/', [ContasController::class, 'store'])->defaults('tipo', $tipo)->name("{$prefixo}.store");
            Route::get('/{id}/edit', [ContasController::class, 'edit'])->defaults('tipo', $tipo)->name("{$prefixo}.edit");
            Route::put('/{id}', [ContasController::class, 'update'])->defaults('tipo', $tipo)->name("{$prefixo}.update");
            Route::delete('/{id}', [ContasController::class, 'destroy'])->defaults('tipo', $tipo)->name("{$prefixo}.destroy");
            Route::put("/{id}/{$acaoPagar}", [ContasController::class, 'pagar'])->defaults('tipo', $tipo)->name("financeiro.{$prefixo}.{$acaoPagar}");
            Route::put("/{id}/{$acaoCancelar}", [ContasController::class, 'cancelar'])->defaults('tipo', $tipo)->name("financeiro.{$prefixo}.{$acaoCancelar}");
        });
    }

    Route::resource('financeiro/lancamentos', LancamentosController::class);
    Route::put('/financeiro/lancamentos/{id}/pagar', [LancamentosController::class, 'pagar'])->name('financeiro.lancamentos.pagar');
    Route::put('/financeiro/lancamentos/{id}/cancelar-recebimento', [LancamentosController::class, 'cancelarRecebimento'])->name('financeiro.lancamentos.cancelar-recebimento');

    Route::get('/financeiro/extrato', [ExtratoController::class, 'index'])->name('financeiro.extrato');

    // ---------- FORMAS DE PAGAMENTO E CARTÕES DE CRÉDITO (com fatura) ----------
    // Atendimentos dos profissionais conveniados/contratados no mês, para pagamento (só números, sem nomes dos atendidos)
    Route::get('/financeiro/atendimentos-profissionais', [\App\Http\Controllers\Financeiro\AtendimentosProfissionaisController::class, 'index'])->name('financeiro.atendimentos.index');
    Route::get('/financeiro/atendimentos-profissionais/exportar', [\App\Http\Controllers\Financeiro\AtendimentosProfissionaisController::class, 'exportar'])->name('financeiro.atendimentos.exportar');
    Route::get('/financeiro/grupos-de-despesa', [\App\Http\Controllers\Financeiro\GruposDespesaController::class, 'index'])->name('financeiro.grupos.index');
    Route::post('/financeiro/grupos-de-despesa', [\App\Http\Controllers\Financeiro\GruposDespesaController::class, 'store'])->name('financeiro.grupos.store');
    Route::post('/financeiro/grupos-de-despesa/despesas', [\App\Http\Controllers\Financeiro\GruposDespesaController::class, 'classificar'])->name('financeiro.grupos.classificar');
    Route::put('/financeiro/grupos-de-despesa/{grupo}', [\App\Http\Controllers\Financeiro\GruposDespesaController::class, 'update'])->name('financeiro.grupos.update');
    Route::get('/financeiro/formas-de-pagamento', [\App\Http\Controllers\Financeiro\FormasPagamentoController::class, 'index'])->name('financeiro.formas.index');
    Route::post('/financeiro/formas-de-pagamento', [\App\Http\Controllers\Financeiro\FormasPagamentoController::class, 'store'])->name('financeiro.formas.store');
    Route::put('/financeiro/formas-de-pagamento/{forma}', [\App\Http\Controllers\Financeiro\FormasPagamentoController::class, 'update'])->name('financeiro.formas.update');
    Route::get('/financeiro/cartoes', [\App\Http\Controllers\Financeiro\CartoesController::class, 'index'])->name('financeiro.cartoes.index');
    Route::post('/financeiro/cartoes', [\App\Http\Controllers\Financeiro\CartoesController::class, 'store'])->name('financeiro.cartoes.store');
    Route::put('/financeiro/cartoes/{cartao}', [\App\Http\Controllers\Financeiro\CartoesController::class, 'update'])->name('financeiro.cartoes.update');
    Route::get('/financeiro/cartoes/faturas/{fatura}', [\App\Http\Controllers\Financeiro\CartoesController::class, 'fatura'])->name('financeiro.cartoes.fatura');
    Route::post('/financeiro/cartoes/faturas/{fatura}/pagar', [\App\Http\Controllers\Financeiro\CartoesController::class, 'pagar'])->name('financeiro.cartoes.pagar');
    Route::post('/financeiro/cartoes/faturas/{fatura}/reabrir', [\App\Http\Controllers\Financeiro\CartoesController::class, 'reabrir'])->name('financeiro.cartoes.reabrir');

    // ---------- COBRANÇAS AOS ASSOCIADOS (tipos e preços, lote, baixa, integração bancária) ----------
    Route::get('/financeiro/cobrancas', [\App\Http\Controllers\Financeiro\CobrancasController::class, 'index'])->name('cobrancas.index');
    Route::post('/financeiro/cobrancas', [\App\Http\Controllers\Financeiro\CobrancasController::class, 'store'])->name('cobrancas.store');
    Route::post('/financeiro/cobrancas/lote', [\App\Http\Controllers\Financeiro\CobrancasController::class, 'lote'])->name('cobrancas.lote');
    Route::get('/financeiro/cobrancas/configurar', [\App\Http\Controllers\Financeiro\CobrancasController::class, 'config'])->name('cobrancas.config');
    Route::post('/financeiro/cobrancas/configurar', [\App\Http\Controllers\Financeiro\CobrancasController::class, 'salvarConfig'])->middleware('password.confirm')->name('cobrancas.config.salvar');
    Route::post('/financeiro/cobrancas/tipos', [\App\Http\Controllers\Financeiro\CobrancasController::class, 'salvarTipo'])->name('cobrancas.tipos.store');
    Route::put('/financeiro/cobrancas/tipos/{tipo}', [\App\Http\Controllers\Financeiro\CobrancasController::class, 'salvarTipo'])->name('cobrancas.tipos.update');
    Route::get('/financeiro/cobrancas/{cobranca}', [\App\Http\Controllers\Financeiro\CobrancasController::class, 'show'])->whereNumber('cobranca')->name('cobrancas.show');
    Route::post('/financeiro/cobrancas/{cobranca}/baixar', [\App\Http\Controllers\Financeiro\CobrancasController::class, 'baixar'])->name('cobrancas.baixar');
    Route::post('/financeiro/cobrancas/{cobranca}/cancelar', [\App\Http\Controllers\Financeiro\CobrancasController::class, 'cancelar'])->name('cobrancas.cancelar');
    Route::post('/financeiro/cobrancas/{cobranca}/reenviar', [\App\Http\Controllers\Financeiro\CobrancasController::class, 'reenviar'])->name('cobrancas.reenviar');

    //////////////////////////////// ********* RELATÓRIOS ********* \\\\\\\\\\\\\\\\\\\
    // ---------- EXPORTAR / IMPORTAR (contador) E EXTRATO OFX ----------
    Route::get('/financeiro/exportar', [\App\Http\Controllers\Financeiro\ExportarImportarController::class, 'index'])->name('financeiro.exportar.index');
    Route::get('/financeiro/exportar/{formato}', [\App\Http\Controllers\Financeiro\ExportarImportarController::class, 'exportar'])->name('financeiro.exportar.baixar');
    Route::get('/financeiro/importar-planilha/modelo', [\App\Http\Controllers\Financeiro\ExportarImportarController::class, 'modeloPlanilha'])->name('financeiro.importar-planilha.modelo');
    Route::post('/financeiro/importar-planilha', [\App\Http\Controllers\Financeiro\ExportarImportarController::class, 'lerPlanilha'])->name('financeiro.importar-planilha.ler');
    Route::post('/financeiro/importar-planilha/gravar', [\App\Http\Controllers\Financeiro\ExportarImportarController::class, 'gravarPlanilha'])->name('financeiro.importar-planilha.gravar');
    Route::get('/financeiro/extrato-ofx', [\App\Http\Controllers\Financeiro\ExportarImportarController::class, 'ofx'])->name('financeiro.ofx.index');
    Route::post('/financeiro/extrato-ofx', [\App\Http\Controllers\Financeiro\ExportarImportarController::class, 'lerOfx'])->name('financeiro.ofx.ler');
    Route::post('/financeiro/extrato-ofx/gravar', [\App\Http\Controllers\Financeiro\ExportarImportarController::class, 'gravarOfx'])->name('financeiro.ofx.gravar');
    Route::get('/financeiro/contador', [\App\Http\Controllers\Financeiro\ContadorController::class, 'config'])->name('financeiro.contador.config');
    Route::post('/financeiro/contador', [\App\Http\Controllers\Financeiro\ContadorController::class, 'salvarConfig'])->middleware('password.confirm')->name('financeiro.contador.salvar');

    Route::get('/financeiro/relatorios/resultado', [RelatoriosFinanceirosController::class, 'resultado'])->name('financeiro.relatorios.resultado');
    Route::get('/financeiro/relatorios/fluxo-de-caixa', [RelatoriosFinanceirosController::class, 'fluxo'])->name('financeiro.relatorios.fluxo');
});

// Minha Página → Minhas cobranças (o associado vê só as dele)
Route::middleware(['auth', 'role:associado'])->prefix('minhas-cobrancas')->group(function () {
    Route::get('/', [\App\Http\Controllers\Associado\MinhasCobrancasController::class, 'index'])->name('minhas-cobrancas.index');
    Route::get('/{cobranca}', [\App\Http\Controllers\Associado\MinhasCobrancasController::class, 'show'])->name('minhas-cobrancas.show');
});

// Área do contador: só leitura, nas áreas liberadas pela ASPRA, até a validade do acesso (middleware "contador")
Route::middleware(['auth', 'role:contador|presidente|presidente_deliberativo|financeiro', 'contador'])->prefix('contador')->name('contador.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Financeiro\ContadorController::class, 'index'])->name('index');
    Route::get('/lancamentos', [\App\Http\Controllers\Financeiro\ContadorController::class, 'lancamentos'])->middleware('contador:lancamentos')->name('lancamentos');
    Route::get('/extrato', [\App\Http\Controllers\Financeiro\ContadorController::class, 'extrato'])->middleware('contador:extrato')->name('extrato');
    Route::get('/relatorios', [\App\Http\Controllers\Financeiro\ContadorController::class, 'relatorios'])->middleware('contador:relatorios')->name('relatorios');
    Route::get('/cobrancas', [\App\Http\Controllers\Financeiro\ContadorController::class, 'cobrancas'])->middleware('contador:cobrancas')->name('cobrancas');
    Route::get('/folhas', [\App\Http\Controllers\Financeiro\ContadorController::class, 'folhas'])->middleware('contador:folhas')->name('folhas');
    Route::get('/prestacoes', [\App\Http\Controllers\Financeiro\ContadorController::class, 'prestacoes'])->middleware('contador:prestacoes')->name('prestacoes');
    Route::get('/exportar/{formato}', [\App\Http\Controllers\Financeiro\ExportarImportarController::class, 'exportar'])->middleware('contador:exportar')->name('exportar');
});
