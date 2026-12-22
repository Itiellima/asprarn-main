<?php

use App\Http\Controllers\Protocolo\MeusProtocolosController;
use App\Http\Controllers\Protocolo\ProtocoloConfigController;
use App\Http\Controllers\Protocolo\ProtocoloController;
use App\Http\Controllers\Protocolo\ProtocoloDocumentoController;
use Illuminate\Support\Facades\Route;

// Fase 5 – Protocolo ASPRA (processos e documentos, no estilo do SEI).
// Equipe: o perfil abre a porta; o setor (unidade) define o que cada um vê e faz (ProtocoloService).
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin|moderador|financeiro|conselho_fiscal'])->prefix('protocolo')->group(function () {
    Route::get('/', [ProtocoloController::class, 'index'])->name('protocolo.index');
    Route::post('/setor', [ProtocoloController::class, 'trocarUnidade'])->name('protocolo.trocarUnidade');
    Route::get('/novo', [ProtocoloController::class, 'create'])->name('protocolo.create');
    Route::post('/', [ProtocoloController::class, 'store'])->name('protocolo.store');
    Route::get('/processos/{processo}', [ProtocoloController::class, 'show'])->name('protocolo.show');
    Route::post('/processos/{processo}/receber', [ProtocoloController::class, 'receber'])->name('protocolo.receber');
    Route::post('/processos/{processo}/enviar', [ProtocoloController::class, 'enviar'])->name('protocolo.enviar');
    Route::post('/processos/{processo}/concluir', [ProtocoloController::class, 'concluir'])->name('protocolo.concluir');
    Route::post('/processos/{processo}/reabrir', [ProtocoloController::class, 'reabrir'])->name('protocolo.reabrir');
    Route::post('/processos/{processo}/sobrestar', [ProtocoloController::class, 'sobrestar'])->name('protocolo.sobrestar');
    Route::post('/processos/{processo}/retomar', [ProtocoloController::class, 'retomar'])->name('protocolo.retomar');
    Route::post('/processos/{processo}/diligencia', [ProtocoloController::class, 'diligencia'])->name('protocolo.diligencia');
    Route::post('/processos/{processo}/credenciar', [ProtocoloController::class, 'credenciar'])->name('protocolo.credenciar');
    Route::post('/processos/{processo}/nivel', [ProtocoloController::class, 'nivel'])->name('protocolo.nivel');

    Route::get('/processos/{processo}/documentos/novo', [ProtocoloDocumentoController::class, 'create'])->name('protocolo.documentos.create');
    Route::post('/processos/{processo}/documentos', [ProtocoloDocumentoController::class, 'store'])->name('protocolo.documentos.store');
    Route::post('/processos/{processo}/juntar', [ProtocoloDocumentoController::class, 'juntar'])->name('protocolo.documentos.juntar');
    Route::get('/documentos/{documento}', [ProtocoloDocumentoController::class, 'show'])->name('protocolo.documentos.show');
    Route::get('/documentos/{documento}/editar', [ProtocoloDocumentoController::class, 'edit'])->name('protocolo.documentos.edit');
    Route::put('/documentos/{documento}', [ProtocoloDocumentoController::class, 'update'])->name('protocolo.documentos.update');
    Route::delete('/documentos/{documento}', [ProtocoloDocumentoController::class, 'destroy'])->name('protocolo.documentos.destroy');
    Route::post('/documentos/{documento}/assinar', [ProtocoloDocumentoController::class, 'assinar'])->name('protocolo.documentos.assinar');
    Route::post('/documentos/{documento}/cancelar', [ProtocoloDocumentoController::class, 'cancelar'])->name('protocolo.documentos.cancelar');
    Route::get('/documentos/{documento}/arquivo', [ProtocoloDocumentoController::class, 'arquivo'])->name('protocolo.documentos.arquivo');
    Route::get('/documentos/{documento}/imprimir', [ProtocoloDocumentoController::class, 'imprimir'])->name('protocolo.documentos.imprimir');
});

// Configuração (setores, membros e tipos): presidentes e admin
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin'])->prefix('protocolo/configurar')->group(function () {
    Route::get('/', [ProtocoloConfigController::class, 'index'])->name('protocolo.config');
    Route::put('/membros', [ProtocoloConfigController::class, 'salvarMembros'])->name('protocolo.config.membros');
    Route::post('/setores', [ProtocoloConfigController::class, 'salvarUnidade'])->name('protocolo.config.unidade.store');
    Route::put('/setores/{unidade}', [ProtocoloConfigController::class, 'salvarUnidade'])->name('protocolo.config.unidade.update');
    Route::post('/tipos', [ProtocoloConfigController::class, 'salvarTipo'])->name('protocolo.config.tipo.store');
    Route::put('/tipos/{tipo}', [ProtocoloConfigController::class, 'salvarTipo'])->name('protocolo.config.tipo.update');
});

// Área do associado: protocolar e acompanhar
Route::middleware(['auth', 'role:associado'])->prefix('meus-protocolos')->group(function () {
    Route::get('/', [MeusProtocolosController::class, 'index'])->name('meus-protocolos.index');
    Route::get('/novo', [MeusProtocolosController::class, 'create'])->name('meus-protocolos.create');
    Route::post('/', [MeusProtocolosController::class, 'store'])->name('meus-protocolos.store');
    Route::get('/{processo}', [MeusProtocolosController::class, 'show'])->name('meus-protocolos.show');
    Route::post('/{processo}/responder', [MeusProtocolosController::class, 'responder'])->name('meus-protocolos.responder');
    Route::get('/documentos/{documento}', [MeusProtocolosController::class, 'documento'])->name('meus-protocolos.documento');
});

// Pública: confere a autenticidade de um documento assinado (sem mostrar o conteúdo)
Route::get('/verificar-documento/{codigo}', [ProtocoloDocumentoController::class, 'verificar'])->middleware('throttle:30,1')->name('protocolo.verificar');
