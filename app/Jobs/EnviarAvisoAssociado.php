<?php

namespace App\Jobs;

use App\Models\Notificacao;
use App\Services\Avisos\AvisoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Leva um aviso do sistema ao WhatsApp e/ou e-mail do associado, conforme o que ele deixou marcado (pelo n8n) */
class EnviarAvisoAssociado implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public array $backoff = [120, 600, 1800];

    public function __construct(public int $notificacaoId)
    {
        $this->afterCommit();
    }

    public function handle(AvisoService $avisos): void
    {
        $n = Notificacao::with('associado.contato')->find($this->notificacaoId);
        if ($n) {
            $avisos->enviarPorFora($n);
        }
    }
}
