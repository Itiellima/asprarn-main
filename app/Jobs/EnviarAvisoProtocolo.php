<?php

namespace App\Jobs;

use App\Models\ProtocoloNotificacao;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Entrega ao n8n (webhook N8N_WEBHOOK_PROTOCOLO) um aviso de WhatsApp do Protocolo; o n8n envia pela Evolution.
 *
 * - Único por aviso (ShouldBeUnique): enquanto um envio está na fila, outro não entra. Como o aviso
 *   pendente de um processo é atualizado com a mensagem mais recente, o envio leva sempre a última.
 * - Só marca como entregue quando o n8n responde 2xx; senão tenta de novo (backoff).
 */
class EnviarAvisoProtocolo implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Vale sobre o --tries do queue:work */
    public int $tries = 5;

    /** Espera entre as tentativas: 1 min, 5 min, 15 min, 30 min */
    public array $backoff = [60, 300, 900, 1800];

    /** Lock de "único" dura no máximo 1 hora (se o worker morrer, não trava o aviso para sempre) */
    public int $uniqueFor = 3600;

    public function __construct(public int $notificacaoId)
    {
        // Só entra na fila depois que a transação do andamento for gravada
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->notificacaoId;
    }

    public function handle(): void
    {
        $aviso = ProtocoloNotificacao::find($this->notificacaoId);

        if (!$aviso || $aviso->entregue_ao_n8n_em || !$aviso->telefone) {
            return; // já entregue, apagado com o processo, ou sem telefone
        }

        $url = config('services.n8n.webhook_protocolo');
        if (blank($url)) {
            Log::warning("Aviso do protocolo #{$aviso->id} não enviado: falta N8N_WEBHOOK_PROTOCOLO no .env.");

            return; // continua pendente; sai no próximo aviso do processo, depois de configurar
        }

        $resp = Http::timeout(20)
            ->withHeaders(['x-api-key' => (string) config('services.n8n.token')])
            ->post($url, [
                'numero' => $aviso->telefone,
                'mensagem' => $aviso->mensagem,
                // Número marcado como "dos avisos automáticos" em Atendimento → Configurar (padrão: AspraAdm)
                'instancia' => \App\Models\Whatsapp\Canal::where('padrao', true)->where('ativo', true)->value('instancia') ?? 'AspraAdm',
            ]);

        if (!$resp->successful()) {
            // Exceção = nova tentativa pela fila, no intervalo do $backoff
            throw new RuntimeException("n8n respondeu HTTP {$resp->status()} ao aviso do protocolo #{$aviso->id}.");
        }

        $aviso->forceFill(['entregue_ao_n8n_em' => now()])->save();
    }
}
