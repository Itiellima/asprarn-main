<?php

namespace App\Jobs;

use App\Models\Whatsapp\Mensagem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Entrega ao n8n (webhook N8N_WEBHOOK_WHATSAPP) uma mensagem do atendimento; o n8n envia pela Evolution,
 * pelo número (instância) em que a conversa chegou.
 */
class EnviarMensagemWhatsapp implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public array $backoff = [10, 60, 300, 900];

    public function __construct(public int $mensagemId, public string $texto)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        $m = Mensagem::with('conversa.canal')->find($this->mensagemId);
        if (!$m || $m->envio === 'enviada') {
            return;
        }

        $url = config('services.n8n.webhook_whatsapp');
        if (blank($url)) {
            Log::warning("Mensagem de atendimento #{$m->id} não enviada: falta N8N_WEBHOOK_WHATSAPP no .env.");
            $m->forceFill(['envio' => 'falhou'])->save();

            return;
        }

        $resp = Http::timeout(20)
            ->withHeaders(['x-api-key' => (string) config('services.n8n.token')])
            ->post($url, [
                'instancia' => $m->conversa->canal->instancia,
                'numero' => $m->conversa->telefone,
                'mensagem' => $this->texto,
            ]);

        if (!$resp->successful()) {
            throw new RuntimeException("n8n respondeu HTTP {$resp->status()} à mensagem de atendimento #{$m->id}.");
        }

        $m->forceFill(['envio' => 'enviada', 'enviada_em' => now(), 'externo_id' => $resp->json('id') ?: $m->externo_id])->save();
    }

    public function failed(\Throwable $e): void
    {
        Mensagem::whereKey($this->mensagemId)->update(['envio' => 'falhou']);
    }
}
