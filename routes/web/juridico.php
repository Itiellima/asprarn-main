<?php

use App\Http\Controllers\Atendimento\AdvogadoController;
use App\Http\Controllers\Atendimento\AtendimentoController;
use App\Http\Controllers\Juridico\AssociadoController;
use App\Http\Controllers\Juridico\IntegracaoController;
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
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|coordenador_juridico|advogado|estagiario|secretaria_juridica'])->prefix('juridico')->name('juridico.')->group(function () {
    Route::get('/', PainelController::class)->name('painel');

    Route::get('/casos', [CasoController::class, 'index'])->name('casos.index');
    Route::get('/casos/novo', [CasoController::class, 'create'])->name('casos.create');
    Route::post('/casos', [CasoController::class, 'store'])->name('casos.store');
    Route::get('/casos/{caso}', [CasoController::class, 'show'])->name('casos.show');
    Route::put('/casos/{caso}', [CasoController::class, 'update'])->name('casos.update');
    Route::post('/casos/{caso}/etapa', [CasoController::class, 'etapa'])->name('casos.etapa');
    Route::post('/casos/{caso}/cnj', [CasoController::class, 'atualizarCnj'])->middleware('throttle:20,1,juridico-cnj')->name('casos.cnj');
    Route::post('/casos/{caso}/encerrar', [CasoController::class, 'encerrar'])->name('casos.encerrar');
    Route::post('/casos/{caso}/reabrir', [CasoController::class, 'reabrir'])->name('casos.reabrir');
    Route::post('/casos/{caso}/nota', [CasoController::class, 'nota'])->name('casos.nota');
    Route::post('/casos/{caso}/associados', [CasoController::class, 'vincular'])->name('casos.vincular');
    Route::delete('/casos/{caso}/associados/{associado}', [CasoController::class, 'desvincular'])->name('casos.desvincular');
    // Distribuição pela coordenação (Coordenador(a) Jurídico(a) e Presidências; o CasoService confere)
    Route::post('/casos/{caso}/distribuir', [CasoController::class, 'distribuir'])->name('casos.distribuir');
    Route::post('/casos/{caso}/triagem', [CasoController::class, 'triagem'])->name('casos.triagem');

    Route::post('/casos/{caso}/documentos', [DocumentoController::class, 'store'])->name('documentos.store');
    Route::post('/casos/{caso}/peca', [DocumentoController::class, 'gerarPeca'])->name('documentos.peca');
    // Peça com IA: a IA redige sem ver os dados pessoais; o sistema preenche; o advogado revisa e guarda
    Route::post('/casos/{caso}/peca-ia', [\App\Http\Controllers\Juridico\PecaIaController::class, 'gerar'])->middleware('throttle:10,1,juridico-peca-ia')->name('pecaia.gerar');
    Route::post('/casos/{caso}/peca-ia/salvar', [\App\Http\Controllers\Juridico\PecaIaController::class, 'salvar'])->name('pecaia.salvar');
    Route::post('/casos/{caso}/protocolo', [DocumentoController::class, 'organizar'])->name('documentos.organizar');
    Route::get('/casos/{caso}/protocolo.zip', [DocumentoController::class, 'zip'])->name('documentos.zip');
    Route::get('/documentos/{documento}', [DocumentoController::class, 'baixar'])->name('documentos.baixar');
    Route::post('/documentos/{documento}/assinar', [DocumentoController::class, 'assinar'])->name('documentos.assinar');
    Route::post('/documentos/{documento}/cancelar', [DocumentoController::class, 'cancelar'])->name('documentos.cancelar');

    // Consulta (só leitura) aos dados dos associados; cada ficha aberta fica na auditoria
    Route::get('/associados', [AssociadoController::class, 'index'])->name('associados.index');
    Route::get('/associados/{associado}', [AssociadoController::class, 'show'])->name('associados.show');

    // "Jurídico informa": a equipe escreve; o(a) Coordenador(a) Jurídico(a) ou a Presidência publica (o serviço confere)
    Route::get('/publicacoes', [\App\Http\Controllers\Juridico\PublicacaoController::class, 'index'])->name('publicacoes.index');
    Route::post('/publicacoes', [\App\Http\Controllers\Juridico\PublicacaoController::class, 'salvar'])->name('publicacoes.store');
    Route::put('/publicacoes/{publicacao}', [\App\Http\Controllers\Juridico\PublicacaoController::class, 'salvar'])->name('publicacoes.update');
    Route::post('/publicacoes/{publicacao}/decidir', [\App\Http\Controllers\Juridico\PublicacaoController::class, 'decidir'])->name('publicacoes.decidir');

    Route::get('/modelos', [ModeloController::class, 'index'])->name('modelos.index');
    Route::get('/modelos/texto/novo', [ModeloController::class, 'novoTexto'])->name('modelos.texto.novo');
    Route::post('/modelos/texto', [ModeloController::class, 'salvarTexto'])->name('modelos.texto.store');
    Route::get('/modelos/{modelo}/texto', [ModeloController::class, 'editarTexto'])->name('modelos.texto.edit');
    Route::put('/modelos/{modelo}/texto', [ModeloController::class, 'salvarTexto'])->name('modelos.texto.update');
    Route::post('/modelos', [ModeloController::class, 'store'])->name('modelos.store');
    Route::put('/modelos/{modelo}', [ModeloController::class, 'update'])->name('modelos.update');
    Route::get('/modelos/{modelo}/{versao}', [ModeloController::class, 'baixar'])->whereIn('versao', ['word', 'visual_law'])->name('modelos.baixar');

    // Configuração: tipos de caso (perguntas da triagem e documentos exigidos) e OAB da equipe
    Route::middleware('role:presidente|presidente_deliberativo|admin')->prefix('configurar')->group(function () {
        Route::get('/tipos', [TipoCasoController::class, 'index'])->name('tipos.index');
        Route::post('/tipos', [TipoCasoController::class, 'store'])->name('tipos.store');
        Route::put('/tipos/{tipo}', [TipoCasoController::class, 'update'])->name('tipos.update');
    });

    // Equipe e OAB: a coordenação (Coordenador(a) Jurídico(a) e Presidências) dá e tira os perfis da equipe
    Route::middleware('role:presidente|presidente_deliberativo|admin|coordenador_juridico')->prefix('configurar')->group(function () {
        Route::get('/equipe', [EquipeController::class, 'index'])->name('equipe.index');
        Route::put('/equipe/{usuario}', [EquipeController::class, 'update'])->name('equipe.update');
    });
    Route::middleware('role:presidente|presidente_deliberativo|coordenador_juridico')->prefix('configurar')->group(function () {
        Route::post('/equipe/incluir', [EquipeController::class, 'incluir'])->name('equipe.incluir');
        Route::delete('/equipe/{usuario}/{perfil}', [EquipeController::class, 'retirar'])->name('equipe.retirar');
    });
});

// Página que o associado abre pelo link da triagem (sem login: token + confirmação do CPF)
Route::middleware('throttle:30,1,juridico-triagem')->prefix('triagem')->name('juridico.triagem.')->group(function () {
    Route::get('{token}', [TriagemPublicaController::class, 'inicio'])->name('inicio');
    Route::post('{token}/confirmar', [TriagemPublicaController::class, 'confirmar'])->name('confirmar');
    Route::post('{token}', [TriagemPublicaController::class, 'responder'])->name('responder');
});

// Unificação (24/12/2026): a agenda de atendimentos com advogado e o cadastro de advogados ficam no Jurídico.
// Os nomes das rotas continuam os mesmos (atendimentos.*, advogados.*); a secretaria (moderador) continua marcando.
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin|moderador|advogado|estagiario|secretaria_juridica'])->prefix('juridico')->group(function () {
    Route::get('/agenda', [AtendimentoController::class, 'index'])->name('atendimentos.index');
    Route::get('/agenda/marcar', [AtendimentoController::class, 'create'])->name('atendimentos.create');
    Route::post('/agenda', [AtendimentoController::class, 'store'])->name('atendimentos.store');
    Route::get('/agenda/{atendimento}', [AtendimentoController::class, 'show'])->name('atendimentos.show');
    Route::put('/agenda/{atendimento}', [AtendimentoController::class, 'update'])->name('atendimentos.update');
    Route::put('/agenda/{atendimento}/remarcar', [AtendimentoController::class, 'remarcar'])->name('atendimentos.remarcar');
    Route::post('/agenda/{atendimento}/cancelar', [AtendimentoController::class, 'cancelar'])->name('atendimentos.cancelar');
    Route::post('/agenda/{atendimento}/concluir', [AtendimentoController::class, 'concluir'])->name('atendimentos.concluir');
    Route::post('/agenda/{atendimento}/faltou', [AtendimentoController::class, 'faltou'])->name('atendimentos.faltou');

    Route::get('/advogados', [AdvogadoController::class, 'index'])->name('advogados.index');
    Route::post('/advogados', [AdvogadoController::class, 'store'])->name('advogados.store');
    Route::get('/advogados/{advogado}/edit', [AdvogadoController::class, 'edit'])->name('advogados.edit');
    Route::put('/advogados/{advogado}', [AdvogadoController::class, 'update'])->name('advogados.update');
    Route::delete('/advogados/{advogado}', [AdvogadoController::class, 'destroy'])->name('advogados.destroy');
});

// Abrir um caso a partir do atendimento da agenda ou da conversa do WhatsApp (só a equipe jurídica abre casos)
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|advogado|estagiario|secretaria_juridica'])->prefix('juridico')->name('juridico.')->group(function () {
    Route::post('/agenda/{atendimento}/caso', [IntegracaoController::class, 'casoDoAtendimento'])->name('caso.atendimento');
    Route::post('/whatsapp/{conversa}/caso', [IntegracaoController::class, 'casoDaConversa'])->name('caso.conversa');
});

// Endereços antigos continuam funcionando
Route::middleware('auth')->group(function () {
    Route::redirect('/atendimentos', '/juridico/agenda', 301);
    Route::redirect('/atendimentos/create', '/juridico/agenda/marcar', 301);
    Route::get('/atendimentos/{id}', fn ($id) => redirect('/juridico/agenda/' . (int) $id, 301))->whereNumber('id');
    Route::redirect('/advogados', '/juridico/advogados', 301);
});

// Minha Página → Meus processos (o associado vê só os dele; informações públicas e decisões liberadas pela equipe)
Route::middleware(['auth', 'role:associado'])->prefix('meus-processos')->name('meus-processos.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Associado\MeusProcessosController::class, 'index'])->name('index');
    Route::post('/arquivados', [\App\Http\Controllers\Associado\MeusProcessosController::class, 'arquivados'])->name('arquivados');
    Route::get('/documentos/{documento}', [\App\Http\Controllers\Associado\MeusProcessosController::class, 'documento'])->name('documento');
});
