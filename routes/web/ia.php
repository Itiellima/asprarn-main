<?php

use App\Http\Controllers\Ia\IaController;
use Illuminate\Support\Facades\Route;

// Configuração da IA: só presidentes e admin.
// A senha é pedida já ao abrir a tela: pedida só ao salvar, o sistema voltava sem gravar o que foi marcado.
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin'])->prefix('inteligencia-artificial/configurar')->group(function () {
    Route::get('/', [IaController::class, 'config'])->middleware('password.confirm')->name('ia.config');
    Route::post('/', [IaController::class, 'salvarConfig'])->middleware('password.confirm')->name('ia.config.salvar');
    Route::post('/chaves/{token}/revogar', [IaController::class, 'revogarQualquer'])->name('ia.config.revogar');
});

// Assistente e conector: a equipe (o controlador confere o perfil ligado na configuração)
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin|moderador|financeiro|conselho_fiscal|advogado|estagiario|secretaria_juridica|comissao|comissao_eleitoral'])
    ->prefix('inteligencia-artificial')->group(function () {
        Route::get('/assistente', [IaController::class, 'assistente'])->name('ia.assistente');
        Route::post('/gerar', [IaController::class, 'gerar'])->middleware('throttle:20,1,ia-gerar')->name('ia.gerar');
        Route::get('/conectar-ao-claude', [IaController::class, 'conector'])->middleware('password.confirm')->name('ia.conector');
        Route::post('/conectar-ao-claude', [IaController::class, 'gerarChave'])->middleware('password.confirm')->name('ia.conector.gerar');
        Route::post('/conectar-ao-claude/{token}/revogar', [IaController::class, 'revogarMinha'])->name('ia.conector.revogar');
    });
