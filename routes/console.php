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

// Níveis de acesso: todo dia, quem terminou o mandato sai do setor e quem assumiu entra (Protocolo → setores por cargo)
Illuminate\Support\Facades\Schedule::call(fn () => app(App\Services\Protocolo\SetoresPorCargoService::class)->sincronizar())
    ->dailyAt('00:10')->name('setores-por-cargo')->withoutOverlapping()->onOneServer();

// Jurídico: dados públicos dos processos pelo CNJ (DataJud), de madrugada
Illuminate\Support\Facades\Schedule::command('juridico:atualizar-processos')->dailyAt('03:20')->withoutOverlapping()->onOneServer();

// Atendimento por WhatsApp: apaga fotos, documentos e áudios dos atendimentos encerrados há mais tempo que o prazo
Artisan::command('aspra:limpar-arquivos-whatsapp', function () {
    $n = app(App\Services\Whatsapp\ArquivoAtendimento::class)->limpar();
    $this->info("Arquivos do atendimento apagados: {$n}.");
})->purpose('Apaga os arquivos do WhatsApp depois do prazo (os guardados ficam)');

Illuminate\Support\Facades\Schedule::command('aspra:limpar-arquivos-whatsapp')->dailyAt('03:40')->withoutOverlapping()->onOneServer();

// Vídeo: encerra atendimentos e reuniões que ficaram vazios (a trava vence em 5 minutos, caso o contêiner caia no meio)
Artisan::command('aspra:encerrar-chamadas-vazias', function () {
    $n = app(App\Services\Video\EncerramentoAutomatico::class)->executar();
    $this->info("Encerrados: {$n['atendimentos']} atendimento(s) e {$n['reunioes']} reunião(ões).");
})->purpose('Encerra as chamadas de vídeo sem ninguém');

Illuminate\Support\Facades\Schedule::command('aspra:encerrar-chamadas-vazias')->everyMinute()->withoutOverlapping(5)->onOneServer();

// Acerta na hora os setores pelo cargo na Diretoria e o perfil de setor (a rotina diária faz isso às 00:10)
Illuminate\Support\Facades\Artisan::command('aspra:sincronizar-setores', function () {
    $n = app(App\Services\Protocolo\SetoresPorCargoService::class)->sincronizar();
    $this->info("Setores pelo cargo sincronizados ({$n} alteração(ões)).");
})->purpose('Sincroniza os setores do Protocolo com os cargos da Diretoria');
