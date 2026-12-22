<?php

use App\Http\Controllers\Controle\AssinaturaController;
use Illuminate\Support\Facades\Route;

// Fase 4 – assinatura de documentos (RUK ou gov.br).
// Gestores: presidente, presidente do Conselho Deliberativo, admin, moderador e financeiro.
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin|moderador|financeiro'])->group(function () {
    Route::get('/assinaturas', [AssinaturaController::class, 'index'])->name('assinaturas.index');
    Route::get('/assinaturas/novo', [AssinaturaController::class, 'create'])->name('assinaturas.create');
    Route::post('/assinaturas', [AssinaturaController::class, 'store'])->name('assinaturas.store');
    Route::post('/assinaturas/testar-conexao', [AssinaturaController::class, 'testarConexao'])->name('assinaturas.testarConexao');
    Route::post('/assinaturas/{assinatura}/enviar', [AssinaturaController::class, 'enviar'])->name('assinaturas.enviar');
    Route::post('/assinaturas/{assinatura}/atualizar', [AssinaturaController::class, 'atualizar'])->name('assinaturas.atualizar');
    Route::post('/assinaturas/{assinatura}/lembrete', [AssinaturaController::class, 'lembrete'])->name('assinaturas.lembrete');
    Route::delete('/assinaturas/{assinatura}', [AssinaturaController::class, 'destroy'])->name('assinaturas.destroy');
});

// Signatários (qualquer usuário logado; o controller confere se a pessoa assina o documento)
Route::middleware(['auth'])->group(function () {
    Route::get('/minhas-assinaturas', [AssinaturaController::class, 'minhas'])->name('assinaturas.minhas');
    Route::get('/assinaturas/{assinatura}', [AssinaturaController::class, 'show'])->name('assinaturas.show');
    Route::get('/assinaturas/{assinatura}/baixar/{versao}', [AssinaturaController::class, 'baixar'])->name('assinaturas.baixar');
    Route::post('/assinaturas/{assinatura}/govbr/{signatario}', [AssinaturaController::class, 'enviarGovbr'])->name('assinaturas.enviarGovbr');
});
