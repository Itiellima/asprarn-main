<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');


// Endpoints chamados pelo n8n (exigem o header x-api-key)
Route::middleware(App\Http\Middleware\VerificarTokenN8n::class)->group(function () {
    Route::get('/automacoes/executar', [App\Http\Controllers\Admin\Gestao\AutomacaoController::class, 'executar']);
    Route::post('/automacoes/executar', [App\Http\Controllers\Admin\Gestao\AutomacaoController::class, 'executar']);

    // Assinaturas na RUK: o n8n chama a cada 15 minutos para buscar os documentos já assinados
    Route::post('/assinaturas/sincronizar', fn () => response()->json(['status' => 'ok'] + app(App\Services\Assinaturas\AssinaturaService::class)->sincronizarPendentes()));

    Route::get('/automacoes/test', [App\Http\Controllers\Admin\Gestao\AutomacaoController::class, 'test']);
    Route::post('/automacoes/test', [App\Http\Controllers\Admin\Gestao\AutomacaoController::class, 'test']);
});
