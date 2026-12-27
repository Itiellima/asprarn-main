<?php

use App\Http\Controllers\Votacao\EleitorController;
use App\Http\Controllers\Votacao\PleitoController;
use App\Http\Middleware\VotanteAutenticado;
use Illuminate\Support\Facades\Route;

// Votação ASPRA: eleições por chapa, regionais, deliberações de diretoria/conselho e consultas aos associados.

// ---------------------------------------------------------------- gestão (Comissão Eleitoral, presidente e admin)
Route::middleware(['auth', 'role:presidente|admin|comissao_eleitoral'])->prefix('votacao/gestao')->name('votacao.gestao.')->group(function () {
    Route::get('/', [PleitoController::class, 'index'])->name('index');
    Route::get('/nova', [PleitoController::class, 'create'])->name('create');
    Route::post('/', [PleitoController::class, 'store'])->name('store');
    Route::get('/{pleito}', [PleitoController::class, 'show'])->name('show');
    Route::get('/{pleito}/editar', [PleitoController::class, 'edit'])->name('edit');
    Route::put('/{pleito}', [PleitoController::class, 'update'])->name('update');

    Route::post('/{pleito}/cedulas', [PleitoController::class, 'cedula'])->name('cedulas.store');
    Route::put('/{pleito}/cedulas/{cedula}', [PleitoController::class, 'cedula'])->name('cedulas.update');
    Route::delete('/cedulas/{cedula}', [PleitoController::class, 'excluirCedula'])->name('cedulas.destroy');
    Route::post('/cedulas/{cedula}/opcoes', [PleitoController::class, 'opcao'])->name('opcoes.store');
    Route::delete('/opcoes/{opcao}', [PleitoController::class, 'excluirOpcao'])->name('opcoes.destroy');
    Route::get('/opcoes/{opcao}/foto', [PleitoController::class, 'foto'])->name('opcoes.foto');

    Route::post('/{pleito}/folha', [PleitoController::class, 'colegio'])->name('colegio');
    Route::post('/{pleito}/eleitores', [PleitoController::class, 'incluirEleitor'])->name('eleitores.incluir');
    Route::delete('/{pleito}/eleitores/{eleitor}', [PleitoController::class, 'retirarEleitor'])->name('eleitores.retirar');
    Route::post('/{pleito}/codigos', [PleitoController::class, 'codigos'])->name('codigos');

    Route::post('/{pleito}/zeresima', [PleitoController::class, 'zeresima'])->name('zeresima');
    Route::post('/{pleito}/encerrar', [PleitoController::class, 'encerrar'])->name('encerrar');
    Route::post('/{pleito}/apurar', [PleitoController::class, 'apurar'])->name('apurar');
    Route::post('/{pleito}/cancelar', [PleitoController::class, 'cancelar'])->name('cancelar');

    Route::get('/{pleito}/relatorio/zeresima', [PleitoController::class, 'relatorioZeresima'])->name('relatorio-zeresima');
    Route::get('/{pleito}/relatorio/resultado', [PleitoController::class, 'resultado'])->name('resultado');
    Route::get('/{pleito}/relatorio/votantes', [PleitoController::class, 'votantes'])->name('votantes');
});

// ---------------------------------------------------------------- eleitor
// Sem conta no sistema: entra com CPF + código de acesso da Comissão Eleitoral (públicas)
Route::get('/votacao/entrar', [EleitorController::class, 'login'])->name('votacao.entrar');
Route::post('/votacao/entrar', [EleitorController::class, 'entrar'])->middleware('throttle:20,1,votacao-entrar')->name('votacao.entrar.enviar');
Route::post('/votacao/sair', [EleitorController::class, 'sair'])->name('votacao.sair');

// Associado logado (área do associado) ou sessão aberta com o código
Route::middleware(VotanteAutenticado::class)->prefix('votacao')->name('votacao.')->group(function () {
    Route::get('/', [EleitorController::class, 'lista'])->name('lista');
    Route::get('/{pleito}', [EleitorController::class, 'cedula'])->whereNumber('pleito')->name('cedula');
    Route::post('/{pleito}/confirmar', [EleitorController::class, 'confirmar'])->whereNumber('pleito')->name('confirmar');
    Route::post('/{pleito}/votar', [EleitorController::class, 'votar'])->whereNumber('pleito')->middleware('throttle:30,1,votacao-votar')->name('votar');
    Route::get('/{pleito}/comprovante', [EleitorController::class, 'comprovante'])->whereNumber('pleito')->name('comprovante');
    Route::get('/{pleito}/resultado', [EleitorController::class, 'resultado'])->whereNumber('pleito')->name('resultado');
    Route::get('/foto/{opcao}', [EleitorController::class, 'foto'])->whereNumber('opcao')->name('foto');
});
