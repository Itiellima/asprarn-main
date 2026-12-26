<?php

use App\Http\Controllers\Associado\CarteirinhaController;
use App\Http\Controllers\Associado\FotoPerfilController;
use App\Http\Controllers\Associado\InformacoesController;
use App\Http\Controllers\Associado\TrocarSenhaController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

// Qualquer usuário logado. Rotas com {id} de associado conferem na AssociadoPolicy
// (app/Policies) se o dado é do próprio associado ou se é admin/moderador.
Route::middleware(['auth'])->group(function () {

    //////////////////////////////// ********* TROCA OBRIGATÓRIA DE SENHA ********* \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\
    Route::get('/trocar-senha', [TrocarSenhaController::class, 'show'])->name('senha.trocar');
    Route::post('/trocar-senha', [TrocarSenhaController::class, 'update'])->name('senha.trocar.salvar');

    //////////////////////////////// ********* DASHBOARD ********* \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\
    Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('verified')->name('dashboard');
    Route::view('/profile', 'profile.show')->name('profile.view');

    //////////////////////////////// ********* DADOS DO ASSOCIADO ********* \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\
    Route::get('/asssociado/informacoes/{id}', [InformacoesController::class, 'show'])->name('associado.informacoes');

    Route::post('/associado/{associadoId}/picture-profile/store', [FotoPerfilController::class, 'store'])->name('associado.picture-profile.store');
    Route::delete('/associado/{associadoId}/picture-profile/destroy', [FotoPerfilController::class, 'destroy'])->name('associado.picture-profile.destroy');

    Route::get('/carteira-associados/{id}', [CarteirinhaController::class, 'horizontal'])->name('carteira-associados');
    Route::get('/carteira-associados1/{id}', [CarteirinhaController::class, 'vertical'])->name('carteira-associados-vertical');
});

// Transparência: números com a decisão final de aprovação (Conselho Fiscal, Conselho Deliberativo ou Assembleia Geral)
Route::middleware(['auth', 'role:associado|presidente|presidente_deliberativo|admin|moderador|financeiro|conselho_fiscal'])->group(function () {
    Route::get('/transparencia', [\App\Http\Controllers\Associado\TransparenciaController::class, 'index'])->name('transparencia.index');
    Route::get('/transparencia/atas/{decisao}', [\App\Http\Controllers\Associado\TransparenciaController::class, 'ata'])->name('transparencia.ata');
});

// Bastidores da Transparência: Presidências (períodos, decisões do Conselho Deliberativo e da Assembleia Geral, aval da divulgação)
// e Tesoureiro (pede a divulgação). O controller confere cada ação.
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|financeiro', 'password.confirm'])->prefix('transparencia/configurar')->name('transparencia.config.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Financeiro\TransparenciaConfigController::class, 'index'])->name('index');
    Route::post('/periodos', [\App\Http\Controllers\Financeiro\TransparenciaConfigController::class, 'periodicidades'])->name('periodos');
    Route::post('/decisoes', [\App\Http\Controllers\Financeiro\TransparenciaConfigController::class, 'registrar'])->name('registrar');
    Route::post('/divulgacoes', [\App\Http\Controllers\Financeiro\TransparenciaConfigController::class, 'pedirDivulgacao'])->name('divulgar');
    Route::post('/divulgacoes/{publicacao}', [\App\Http\Controllers\Financeiro\TransparenciaConfigController::class, 'decidirDivulgacao'])->name('decidir');
    Route::delete('/decisoes/{decisao}', [\App\Http\Controllers\Financeiro\TransparenciaConfigController::class, 'apagar'])->name('apagar');
});
