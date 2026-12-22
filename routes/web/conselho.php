<?php

use App\Http\Controllers\Financeiro\PrestacaoContasController;
use Illuminate\Support\Facades\Route;

// Prestação de contas: tesouraria (financeiro), admin, presidente e Conselho Fiscal.
// O controller confere quem pode fazer cada ação (preparar, enviar, votar, dar ciência).
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin|financeiro|conselho_fiscal'])->group(function () {
    Route::get('/prestacoes', [PrestacaoContasController::class, 'index'])->name('prestacoes.index');
    Route::post('/prestacoes', [PrestacaoContasController::class, 'preparar'])->name('prestacoes.preparar');
    Route::get('/prestacoes/{prestacao}', [PrestacaoContasController::class, 'show'])->whereNumber('prestacao')->name('prestacoes.show');
    Route::get('/prestacoes/{prestacao}/imprimir', [PrestacaoContasController::class, 'imprimir'])->name('prestacoes.imprimir');
    Route::post('/prestacoes/{prestacao}/enviar', [PrestacaoContasController::class, 'enviar'])->name('prestacoes.enviar');
    Route::post('/prestacoes/{prestacao}/perguntar', [PrestacaoContasController::class, 'perguntar'])->name('prestacoes.perguntar');
    Route::post('/prestacoes/esclarecimentos/{esclarecimento}/responder', [PrestacaoContasController::class, 'responder'])->name('prestacoes.responder');
    Route::post('/prestacoes/{prestacao}/votar', [PrestacaoContasController::class, 'votar'])->name('prestacoes.votar');
    Route::post('/prestacoes/{prestacao}/votar-presidente-conselho', [PrestacaoContasController::class, 'votarPresidenteConselho'])->name('prestacoes.votarPresidenteConselho');
    Route::post('/prestacoes/{prestacao}/ajuste', [PrestacaoContasController::class, 'liberarAjuste'])->name('prestacoes.liberarAjuste');
    Route::post('/prestacoes/{prestacao}/ajuste/encerrar', [PrestacaoContasController::class, 'encerrarAjuste'])->name('prestacoes.encerrarAjuste');
    Route::post('/prestacoes/{prestacao}/ciencia', [PrestacaoContasController::class, 'ciencia'])->name('prestacoes.ciencia');
    Route::post('/prestacoes/{prestacao}/reabrir', [PrestacaoContasController::class, 'reabrir'])->name('prestacoes.reabrir');
});
