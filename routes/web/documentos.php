<?php

use App\Http\Controllers\Documentos\MeusDocumentosController;
use App\Http\Controllers\Documentos\PedidosDocumentosController;
use Illuminate\Support\Facades\Route;

// Minha Página → Meus documentos (o associado pede; baixa depois de autorizado)
Route::middleware(['auth', 'role:associado'])->prefix('meus-documentos')->name('meus-documentos.')->group(function () {
    Route::get('/', [MeusDocumentosController::class, 'index'])->name('index');
    Route::post('/pedir/{tipo}', [MeusDocumentosController::class, 'pedir'])->name('pedir');
    Route::get('/baixar/{pedido}', [MeusDocumentosController::class, 'baixar'])->name('baixar');
});

// Caixa de pedidos: a Presidência e o diretor responsável por cada documento (conferido no controlador)
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin|moderador|financeiro|conselho_fiscal|advogado|secretaria_juridica|comissao|associado'])
    ->prefix('pedidos-de-documentos')->name('pedidos-documentos.')->group(function () {
        Route::get('/', [PedidosDocumentosController::class, 'index'])->name('index');
        Route::post('/{pedido}', [PedidosDocumentosController::class, 'decidir'])->middleware('password.confirm')->name('decidir');
    });
