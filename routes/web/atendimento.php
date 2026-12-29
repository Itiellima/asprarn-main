<?php

use App\Http\Controllers\Whatsapp\AtendimentoWhatsappController;
use App\Http\Controllers\Whatsapp\ConfiguracaoController;
use Illuminate\Support\Facades\Route;

// Atendimento por WhatsApp: equipe (o controller confere o setor de cada um)
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin|moderador|financeiro|advogado|estagiario|secretaria_juridica|membro_setor'])
    ->prefix('atendimento-whatsapp')->name('atendimento.')->group(function () {
        Route::get('/', [AtendimentoWhatsappController::class, 'index'])->name('index');
        Route::get('/conversas/{conversa}', [AtendimentoWhatsappController::class, 'show'])->name('show');
        Route::get('/conversas/{conversa}/mensagens', [AtendimentoWhatsappController::class, 'mensagens'])->name('mensagens');
        Route::post('/conversas/{conversa}/assumir', [AtendimentoWhatsappController::class, 'assumir'])->name('assumir');
        Route::post('/conversas/{conversa}/responder', [AtendimentoWhatsappController::class, 'responder'])->name('responder');
        Route::get('/conversas/{conversa}/arquivos/{mensagem}', [AtendimentoWhatsappController::class, 'arquivo'])->name('arquivo');
        Route::post('/conversas/{conversa}/arquivos/{mensagem}/guardar', [AtendimentoWhatsappController::class, 'guardarArquivo'])->name('arquivo.guardar');
        Route::post('/conversas/{conversa}/nota', [AtendimentoWhatsappController::class, 'nota'])->name('nota');
        Route::post('/conversas/{conversa}/transferir', [AtendimentoWhatsappController::class, 'transferir'])->name('transferir');
        Route::post('/conversas/{conversa}/encerrar', [AtendimentoWhatsappController::class, 'encerrar'])->name('encerrar');
        Route::post('/conversas/{conversa}/vincular', [AtendimentoWhatsappController::class, 'vincular'])->name('vincular');
    });

// Números, setores, atendentes e menu do robô: presidentes e admin
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin'])
    ->prefix('atendimento-whatsapp/configurar')->name('atendimento.config')->group(function () {
        Route::get('/', [ConfiguracaoController::class, 'index']);
        Route::post('/numeros', [ConfiguracaoController::class, 'canal'])->name('.canal.store');
        Route::put('/numeros/{canal}', [ConfiguracaoController::class, 'canal'])->name('.canal.update');
        Route::put('/arquivos', [ConfiguracaoController::class, 'arquivos'])->name('.arquivos');
        Route::post('/setores', [ConfiguracaoController::class, 'fila'])->name('.fila.store');
        Route::put('/setores/{fila}', [ConfiguracaoController::class, 'fila'])->name('.fila.update');
    });
