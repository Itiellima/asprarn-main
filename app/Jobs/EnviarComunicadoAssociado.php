<?php

namespace App\Jobs;

use App\Models\ProtocoloPublicacaoDestinatario;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Avisa um associado de uma publicação do Protocolo (edital, convocação, carta...) pelo n8n:
 * webhook N8N_WEBHOOK_COMUNICADO recebe {canal: email|whatsapp, nome, email, numero, instancia, titulo, mensagem, link}.
 * A mensagem só chama para ler e dar ciência na área do associado (o texto não vai no WhatsApp).
 */
class EnviarComunicadoAssociado implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public array $backoff = [120, 600, 1800];

    public function __construct(public int $destinatarioId)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        $d = ProtocoloPublicacaoDestinatario::with(['publicacao', 'associado.contato'])->find($this->destinatarioId);
        if (!$d || !$d->publicacao || $d->publicacao->retirada_em || !$d->associado) {
            return;
        }
        $url = config('services.n8n.webhook_comunicado');
        if (blank($url)) {
            Log::warning("Comunicado #{$d->publicacao_id} não enviado por e-mail/WhatsApp: falta N8N_WEBHOOK_COMUNICADO no .env (o aviso continua na área do associado).");

            return;
        }

        $pub = $d->publicacao;
        $link = rtrim((string) config('app.url'), '/') . '/comunicados/' . $d->id;
        $mensagem = "ASPRA PM/RN: publicamos \"{$pub->titulo}\"." . ($pub->exige_ciencia ? ' Leia e dê ciência' : ' Leia') . " em {$link}";
        $instancia = \App\Models\Whatsapp\Canal::where('padrao', true)->where('ativo', true)->value('instancia') ?? 'AspraAdm';

        // O associado escolhe por onde recebe (Minha Página → Meus avisos); a área dele mostra sempre
        $permitidos = app(\App\Services\Avisos\AvisoService::class)->canais($d->associado);
        foreach (array_intersect((array) $pub->canais, $permitidos) as $canal) {
            if ($canal === 'email' && !$d->email_em && filled($d->associado->contato?->email)) {
                $this->enviar($url, ['canal' => 'email', 'nome' => $d->associado->nome, 'email' => $d->associado->contato->email,
                    'titulo' => $pub->titulo, 'mensagem' => $mensagem, 'link' => $link]);
                $d->update(['email_em' => now()]);
            }
            if ($canal === 'whatsapp' && !$d->whatsapp_em) {
                $telefone = app(\App\Services\AutomacaoService::class)->telefone($d->associado);
                if ($telefone && $telefone !== 'sem telefone') {
                    $this->enviar($url, ['canal' => 'whatsapp', 'nome' => $d->associado->nome, 'numero' => $telefone, 'instancia' => $instancia,
                        'titulo' => $pub->titulo, 'mensagem' => $mensagem, 'link' => $link]);
                    $d->update(['whatsapp_em' => now()]);
                }
            }
        }
    }

    private function enviar(string $url, array $dados): void
    {
        $resp = Http::timeout(20)->withHeaders(['x-api-key' => (string) config('services.n8n.token')])->post($url, $dados);
        if (!$resp->successful()) {
            throw new RuntimeException("n8n respondeu HTTP {$resp->status()} ao comunicado ({$dados['canal']}).");
        }
    }
}
