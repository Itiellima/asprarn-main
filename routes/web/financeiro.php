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
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin|financeiro'])->group(function () {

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

    //////////////////////////////// ********* RELATÓRIOS ********* \\\\\\\\\\\\\\\\\\\
    Route::get('/financeiro/relatorios/resultado', [RelatoriosFinanceirosController::class, 'resultado'])->name('financeiro.relatorios.resultado');
    Route::get('/financeiro/relatorios/fluxo-de-caixa', [RelatoriosFinanceirosController::class, 'fluxo'])->name('financeiro.relatorios.fluxo');
});
