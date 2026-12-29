<?php

use App\Http\Controllers\Protocolo\ComunicadosController;
use App\Http\Controllers\Protocolo\FerramentasController;
use App\Http\Controllers\Protocolo\MeusProtocolosController;
use App\Http\Controllers\Protocolo\ProtocoloConfigController;
use App\Http\Controllers\Protocolo\ProtocoloController;
use App\Http\Controllers\Protocolo\ProtocoloDocumentoController;
use Illuminate\Support\Facades\Route;

// Fase 5 – Protocolo ASPRA (processos e documentos, no estilo do SEI).
// Equipe: o perfil abre a porta; o setor (unidade) define o que cada um vê e faz (ProtocoloService).
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin|moderador|financeiro|conselho_fiscal|comissao|membro_setor'])->prefix('protocolo')->group(function () {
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

    // Ferramentas no estilo do SEI
    Route::get('/para-assinar', [FerramentasController::class, 'paraAssinar'])->name('protocolo.paraAssinar');
    Route::post('/assinar-em-bloco', [FerramentasController::class, 'assinarEmBloco'])->name('protocolo.assinarEmBloco');
    Route::post('/documentos/{documento}/pedir-assinatura', [FerramentasController::class, 'pedirAssinatura'])->name('protocolo.documentos.pedirAssinatura');
    Route::post('/pedidos-assinatura/{pedido}/cancelar', [FerramentasController::class, 'cancelarPedido'])->name('protocolo.pedidos.cancelar');
    Route::post('/documentos/{documento}/publicar', [FerramentasController::class, 'publicar'])->name('protocolo.documentos.publicar');
    Route::get('/publicacoes/{publicacao}', [FerramentasController::class, 'publicacao'])->name('protocolo.publicacoes.show');
    Route::post('/publicacoes/{publicacao}/retirar', [FerramentasController::class, 'retirar'])->name('protocolo.publicacoes.retirar');
    Route::post('/processos/{processo}/relacionar', [FerramentasController::class, 'relacionar'])->name('protocolo.relacionar');
    Route::post('/relacionamentos/{relacionamento}/desfazer', [FerramentasController::class, 'desfazerRelacionamento'])->name('protocolo.relacionamentos.desfazer');
    Route::post('/processos/{processo}/anexar', [FerramentasController::class, 'anexar'])->name('protocolo.anexar');
    Route::post('/processos/{processo}/desanexar', [FerramentasController::class, 'desanexar'])->name('protocolo.desanexar');
    Route::post('/processos/{processo}/ciencia', [FerramentasController::class, 'ciencia'])->name('protocolo.ciencia');
    Route::post('/processos/{processo}/acompanhar', [FerramentasController::class, 'acompanhar'])->name('protocolo.acompanhar');
    Route::post('/processos/{processo}/anotacao', [FerramentasController::class, 'anotar'])->name('protocolo.anotar');
    Route::post('/processos/{processo}/designar', [FerramentasController::class, 'designar'])->name('protocolo.designar');
    Route::post('/designacoes/{designacao}/revogar', [FerramentasController::class, 'revogarDesignacao'])->name('protocolo.designacoes.revogar');
    Route::put('/processos/{processo}/campos', [FerramentasController::class, 'salvarCampos'])->name('protocolo.campos');
});

// Configuração (setores, membros e tipos): presidentes e admin
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin'])->prefix('protocolo/configurar')->group(function () {
    Route::get('/', [ProtocoloConfigController::class, 'index'])->name('protocolo.config');
    Route::put('/membros', [ProtocoloConfigController::class, 'salvarMembros'])->name('protocolo.config.membros');
    Route::post('/setores', [ProtocoloConfigController::class, 'salvarUnidade'])->name('protocolo.config.unidade.store');
    Route::put('/setores/{unidade}', [ProtocoloConfigController::class, 'salvarUnidade'])->name('protocolo.config.unidade.update');
    Route::post('/tipos', [ProtocoloConfigController::class, 'salvarTipo'])->name('protocolo.config.tipo.store');
    Route::put('/tipos/{tipo}', [ProtocoloConfigController::class, 'salvarTipo'])->name('protocolo.config.tipo.update');
    Route::post('/tipos-documento', [ProtocoloConfigController::class, 'salvarTipoDocumento'])->name('protocolo.config.tipodoc.store');
    Route::put('/tipos-documento/{tipoDocumento}', [ProtocoloConfigController::class, 'salvarTipoDocumento'])->name('protocolo.config.tipodoc.update');
    Route::post('/campos', [ProtocoloConfigController::class, 'salvarCampo'])->name('protocolo.config.campo.store');
    Route::put('/campos/{campo}', [ProtocoloConfigController::class, 'salvarCampo'])->name('protocolo.config.campo.update');
    Route::post('/funcoes', [ProtocoloConfigController::class, 'salvarFuncao'])->name('protocolo.config.funcao.store');
    Route::put('/funcoes/{funcao}', [ProtocoloConfigController::class, 'salvarFuncao'])->name('protocolo.config.funcao.update');
    Route::post('/publicadores', [ProtocoloConfigController::class, 'salvarPublicador'])->name('protocolo.config.publicador.store');
    Route::put('/publicadores/{publicador}', [ProtocoloConfigController::class, 'salvarPublicador'])->name('protocolo.config.publicador.update');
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

// Comunicados (publicações do Protocolo) na área do associado, com "Dar ciência"
Route::middleware(['auth', 'role:associado'])->prefix('comunicados')->group(function () {
    Route::get('/', [ComunicadosController::class, 'index'])->name('comunicados.index');
    Route::get('/{destinatario}', [ComunicadosController::class, 'show'])->name('comunicados.show');
    Route::post('/{destinatario}/ciencia', [ComunicadosController::class, 'ciencia'])->name('comunicados.ciencia');
});

// Pública: confere a autenticidade de um documento assinado (sem mostrar o conteúdo)
// Editais e comunicados publicados também no site (públicos)
Route::get('/editais-e-comunicados', [ComunicadosController::class, 'site'])->name('comunicados.site');
Route::get('/editais-e-comunicados/{publicacao}', [ComunicadosController::class, 'siteShow'])->name('comunicados.site.show');

Route::get('/verificar-documento/{codigo}', [ProtocoloDocumentoController::class, 'verificar'])->middleware('throttle:30,1,protocolo-verificar')->name('protocolo.verificar');

// Timbre dos documentos de cada setor: quem é do setor, as Presidências e o Administrador; o do Jurídico também pela equipe do Jurídico
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin|moderador|financeiro|conselho_fiscal|comissao|membro_setor|coordenador_juridico|advogado|secretaria_juridica'])
    ->prefix('protocolo')->group(function () {
        Route::get('/setores/{unidade}/timbre', [\App\Http\Controllers\Protocolo\TimbreSetorController::class, 'edit'])->name('protocolo.timbre.edit');
        Route::put('/setores/{unidade}/timbre', [\App\Http\Controllers\Protocolo\TimbreSetorController::class, 'update'])->name('protocolo.timbre.update');
    });
