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

    // Atendimento por WhatsApp: o n8n repassa cada mensagem recebida nos números da ASPRA
    Route::post('/whatsapp/entrada', function (Illuminate\Http\Request $request) {
        $dados = $request->validate([
            'instancia' => ['required', 'string', 'max:60'], 'numero' => ['required', 'string', 'max:60'],
            'nome' => ['nullable', 'string', 'max:120'], 'texto' => ['nullable', 'string'], 'id' => ['nullable', 'string', 'max:120'],
            'midia_url' => ['nullable', 'string', 'max:500'], 'midia_tipo' => ['nullable', 'string', 'max:30'],
            // Foto, documento ou áudio em base64; sem ele, a conversa mostra o aviso de ver no celular
            'arquivo' => ['nullable', 'array'], 'arquivo.base64' => ['nullable', 'string'], 'arquivo.nome' => ['nullable', 'string', 'max:500'], 'arquivo.motivo' => ['nullable', 'string', 'max:80'],
        ]);
        $c = app(App\Services\Whatsapp\AtendimentoService::class)->receber($dados);

        return response()->json(['status' => $c ? 'ok' : 'ignorada', 'atendimento' => $c?->numero]);
    });

    Route::get('/automacoes/test', [App\Http\Controllers\Admin\Gestao\AutomacaoController::class, 'test']);
    Route::post('/automacoes/test', [App\Http\Controllers\Admin\Gestao\AutomacaoController::class, 'test']);
});

// Conector MCP: usar o sistema de dentro do Claude (ou outra IA com MCP), com a chave pessoal de cada pessoa da equipe.
// Endereço para o Claude: https://<site>/api/mcp/<chave>  (ou /api/mcp com "Authorization: Bearer <chave>")
Route::middleware('throttle:120,1,mcp')->group(function () {
    Route::get('/mcp', [App\Http\Controllers\Ia\McpController::class, 'get']);
    Route::post('/mcp', [App\Http\Controllers\Ia\McpController::class, 'post']);
    Route::get('/mcp/{chave}', [App\Http\Controllers\Ia\McpController::class, 'get']);
    Route::post('/mcp/{chave}', [App\Http\Controllers\Ia\McpController::class, 'post']);
});

// Cobranças: aviso de pagamento do Asaas (header asaas-access-token = ASAAS_WEBHOOK_TOKEN)
Route::post('/cobrancas/asaas', function (Illuminate\Http\Request $request) {
    $token = (string) config('services.asaas.webhook_token');
    abort_unless($token !== '' && hash_equals($token, (string) $request->header('asaas-access-token')), 401);
    $r = app(App\Services\Cobranca\CobrancaService::class)->avisoAsaas($request->all());

    return response()->json(['ok' => true, 'resultado' => $r]);
})->middleware('throttle:300,1,cobrancas-asaas');

// Cobranças: retorno de qualquer banco pelo n8n (x-api-key)
Route::post('/cobrancas/retorno', function (Illuminate\Http\Request $request) {
    $d = $request->validate(['numero' => ['nullable', 'string', 'max:20'], 'provedor_id' => ['nullable', 'string', 'max:120'],
        'status' => ['nullable', 'in:paga,cancelada'], 'pago_em' => ['nullable', 'date'], 'valor_pago' => ['nullable', 'numeric'], 'forma' => ['nullable', 'in:pix,boleto,cartao,transferencia']]);

    return response()->json(['ok' => true, 'resultado' => app(App\Services\Cobranca\CobrancaService::class)->retornoN8n($d)]);
})->middleware([App\Http\Middleware\VerificarTokenN8n::class, 'throttle:300,1,cobrancas-retorno']);
