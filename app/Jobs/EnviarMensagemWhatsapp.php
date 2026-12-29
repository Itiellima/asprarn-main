<?php

namespace App\Jobs;

use App\Models\Whatsapp\Mensagem;
use App\Services\Whatsapp\ArquivoAtendimento;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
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

    /** Com arquivo demora mais; tem de ficar abaixo do retry_after da fila (90 s) */
    public int $timeout = 80;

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

        $arquivo = $m->arquivo_caminho ? $this->arquivo($m) : [];

        $resp = Http::timeout($arquivo ? 60 : 20)
            ->withHeaders(['x-api-key' => (string) config('services.n8n.token')])
            ->post($url, [
                'instancia' => $m->conversa->canal->instancia,
                'numero' => $m->conversa->telefone,
                'mensagem' => $this->texto,
            ] + $arquivo);

        if (!$resp->successful()) {
            throw new RuntimeException("n8n respondeu HTTP {$resp->status()} à mensagem de atendimento #{$m->id}.");
        }

        // Fluxo antigo do n8n manda só o texto e responde 200: sem a confirmação, o arquivo não saiu.
        // Não tenta de novo, para a pessoa não receber a legenda repetida
        if ($arquivo && $resp->json('arquivo') !== true) {
            Log::warning("Arquivo da mensagem de atendimento #{$m->id} não confirmado pelo n8n: confira se o fluxo de saída é o que envia arquivos.");
            $m->forceFill(['envio' => 'falhou'])->save();

            return;
        }

        $m->forceFill(['envio' => 'enviada', 'enviada_em' => now(), 'externo_id' => $resp->json('id') ?: $m->externo_id])->save();
    }

    private function arquivo(Mensagem $m): array
    {
        return [
            // Foto em webp o WhatsApp trata como figurinha: vai como documento
            'tipo' => $m->arquivo_mime === 'image/webp' ? 'documento' : $m->arquivo_tipo,
            'arquivo' => ['base64' => base64_encode((string) Storage::disk(ArquivoAtendimento::DISCO)->get($m->arquivo_caminho)),
                'nome' => $m->arquivo_nome, 'mime' => $m->arquivo_mime],
        ];
    }

    public function failed(\Throwable $e): void
    {
        Mensagem::whereKey($this->mensagemId)->update(['envio' => 'falhou']);
    }
}
