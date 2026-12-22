<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// As automações de WhatsApp são disparadas pelo n8n via /api/automacoes/executar

// Assinaturas na RUK: a RUK não avisa quando o documento é assinado, então o sistema consulta.
// O container roda o agendador (schedule:work no docker/supervisord.conf). O n8n também pode chamar /api/assinaturas/sincronizar.
Artisan::command('assinaturas:sincronizar', function () {
    $r = app(App\Services\Assinaturas\AssinaturaService::class)->sincronizarPendentes();
    $this->info("Consultados: {$r['consultados']} · concluídos: {$r['concluidos']}" . (empty($r['erros']) ? '' : ' · erros: ' . implode(' | ', $r['erros'])));
})->purpose('Consulta a RUK e guarda os PDFs já assinados');

Illuminate\Support\Facades\Schedule::command('assinaturas:sincronizar')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();
