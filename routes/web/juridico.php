<?php

use App\Http\Controllers\Juridico\AssociadoController;
use App\Http\Controllers\Juridico\CasoController;
use App\Http\Controllers\Juridico\DocumentoController;
use App\Http\Controllers\Juridico\EquipeController;
use App\Http\Controllers\Juridico\ModeloController;
use App\Http\Controllers\Juridico\PainelController;
use App\Http\Controllers\Juridico\TipoCasoController;
use App\Http\Controllers\Juridico\TriagemPublicaController;
use Illuminate\Support\Facades\Route;

// Jurídico ASPRA – Etapa J1: casos, triagem pelo link, documentos, modelos de peças e pasta para protocolo.
// O perfil abre a porta; o CasoService decide o que cada um vê (casos sigilosos) e faz (responsáveis).
Route::middleware(['auth', 'role:presidente|admin|advogado|estagiario|secretaria_juridica'])->prefix('juridico')->name('juridico.')->group(function () {
    Route::get('/', PainelController::class)->name('painel');

    Route::get('/casos', [CasoController::class, 'index'])->name('casos.index');
    Route::get('/casos/novo', [CasoController::class, 'create'])->name('casos.create');
    Route::post('/casos', [CasoController::class, 'store'])->name('casos.store');
    Route::get('/casos/{caso}', [CasoController::class, 'show'])->name('casos.show');
    Route::put('/casos/{caso}', [CasoController::class, 'update'])->name('casos.update');
    Route::post('/casos/{caso}/etapa', [CasoController::class, 'etapa'])->name('casos.etapa');
    Route::post('/casos/{caso}/encerrar', [CasoController::class, 'encerrar'])->name('casos.encerrar');
    Route::post('/casos/{caso}/reabrir', [CasoController::class, 'reabrir'])->name('casos.reabrir');
    Route::post('/casos/{caso}/nota', [CasoController::class, 'nota'])->name('casos.nota');
    Route::post('/casos/{caso}/associados', [CasoController::class, 'vincular'])->name('casos.vincular');
    Route::delete('/casos/{caso}/associados/{associado}', [CasoController::class, 'desvincular'])->name('casos.desvincular');
    Route::post('/casos/{caso}/triagem', [CasoController::class, 'triagem'])->name('casos.triagem');

    Route::post('/casos/{caso}/documentos', [DocumentoController::class, 'store'])->name('documentos.store');
    Route::post('/casos/{caso}/peca', [DocumentoController::class, 'gerarPeca'])->name('documentos.peca');
    Route::post('/casos/{caso}/protocolo', [DocumentoController::class, 'organizar'])->name('documentos.organizar');
    Route::get('/casos/{caso}/protocolo.zip', [DocumentoController::class, 'zip'])->name('documentos.zip');
    Route::get('/documentos/{documento}', [DocumentoController::class, 'baixar'])->name('documentos.baixar');
    Route::post('/documentos/{documento}/assinar', [DocumentoController::class, 'assinar'])->name('documentos.assinar');
    Route::post('/documentos/{documento}/cancelar', [DocumentoController::class, 'cancelar'])->name('documentos.cancelar');

    // Consulta (só leitura) aos dados dos associados; cada ficha aberta fica na auditoria
    Route::get('/associados', [AssociadoController::class, 'index'])->name('associados.index');
    Route::get('/associados/{associado}', [AssociadoController::class, 'show'])->name('associados.show');

    Route::get('/modelos', [ModeloController::class, 'index'])->name('modelos.index');
    Route::post('/modelos', [ModeloController::class, 'store'])->name('modelos.store');
    Route::put('/modelos/{modelo}', [ModeloController::class, 'update'])->name('modelos.update');
    Route::get('/modelos/{modelo}/{versao}', [ModeloController::class, 'baixar'])->whereIn('versao', ['word', 'visual_law'])->name('modelos.baixar');

    // Configuração: tipos de caso (perguntas da triagem e documentos exigidos) e OAB da equipe
    Route::middleware('role:presidente|admin')->prefix('configurar')->group(function () {
        Route::get('/tipos', [TipoCasoController::class, 'index'])->name('tipos.index');
        Route::post('/tipos', [TipoCasoController::class, 'store'])->name('tipos.store');
        Route::put('/tipos/{tipo}', [TipoCasoController::class, 'update'])->name('tipos.update');
        Route::get('/equipe', [EquipeController::class, 'index'])->name('equipe.index');
        Route::put('/equipe/{usuario}', [EquipeController::class, 'update'])->name('equipe.update');
    });
});

// Página que o associado abre pelo link da triagem (sem login: token + confirmação do CPF)
Route::middleware('throttle:30,1')->prefix('triagem')->name('juridico.triagem.')->group(function () {
    Route::get('{token}', [TriagemPublicaController::class, 'inicio'])->name('inicio');
    Route::post('{token}/confirmar', [TriagemPublicaController::class, 'confirmar'])->name('confirmar');
    Route::post('{token}', [TriagemPublicaController::class, 'responder'])->name('responder');
});
