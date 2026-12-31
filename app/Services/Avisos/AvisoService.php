<?php

namespace App\Services\Avisos;

use App\Jobs\EnviarAvisoAssociado;
use App\Models\Associado;
use App\Models\Notificacao;
use App\Models\User;
use App\Services\AuditoriaService;
use App\Services\AutomacaoService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Avisos ao associado: por onde ele recebe (sistema sempre; WhatsApp, e-mail e divulgações conforme marcado),
 * envio para um, uma regional ou todos, e a saída pelo n8n (webhook N8N_WEBHOOK_COMUNICADO).
 */
class AvisoService
{
    /** Intervalo entre mensagens de WhatsApp no envio em massa, para o número não ser bloqueado */
    public const SEGUNDOS_ENTRE_WHATSAPP = 8;

    /** Quem manda avisos e muda as preferências do associado: Presidência, Secretaria e Relações Públicas */
    public const PERFIS_EQUIPE = ['presidente', 'presidente_deliberativo', 'moderador', 'membro_setor'];

    public function podeGerir(User $u): bool
    {
        if ($u->hasAnyRole(['presidente', 'presidente_deliberativo', 'moderador'])) {
            return true;
        }

        return $u->hasRole('membro_setor') && $u->unidadesProtocolo()->whereIn('sigla', ['SEC', 'DRP', 'ASSIMP', 'DSOC'])->exists();
    }

    /** O que vale para este aviso, já com as preferências do associado */
    public function canais(Associado $a, string $tipo = 'expediente'): array
    {
        if ($tipo === 'divulgacao' && !$a->aviso_divulgacoes) {
            return []; // não quer divulgação fora do sistema (continua vendo na área dele)
        }

        return array_values(array_filter([
            $a->aviso_whatsapp ? 'whatsapp' : null,
            $a->aviso_email ? 'email' : null,
            ($a->aviso_app ?? true) ? 'app' : null,
        ]));
    }

    public function salvarPreferencias(Associado $a, array $dados, User $quem): void
    {
        $antes = $a->only(['aviso_whatsapp', 'aviso_email', 'aviso_divulgacoes', 'aviso_app']);
        $a->forceFill([
            'aviso_app' => (bool) ($dados['aviso_app'] ?? false),
            'aviso_whatsapp' => (bool) ($dados['aviso_whatsapp'] ?? false),
            'aviso_email' => (bool) ($dados['aviso_email'] ?? false),
            'aviso_divulgacoes' => (bool) ($dados['aviso_divulgacoes'] ?? false),
            'avisos_alterados_por' => $quem->id,
            'avisos_alterados_em' => now(),
        ])->save();
        app(AuditoriaService::class)->registrar('associado_avisos_alterados', [
            'associado_id' => $a->id, 'antes' => $antes, 'depois' => $a->only(array_keys($antes)),
            'por' => $quem->associado_id === $a->id ? 'o próprio associado' : 'equipe',
        ], $quem);
    }

    /** Destinatários: um associado, uma regional ou todos os ativos */
    public function destinatarios(string $alcance, ?int $regionalId = null, ?int $associadoId = null): Builder
    {
        $q = Associado::withoutGlobalScopes();

        return match ($alcance) {
            'um' => $q->whereKey($associadoId ?: 0),
            'regional' => $q->where('regional_id', $regionalId ?: 0)->whereNull('desfiliado_em'),
            default => $q->whereNull('desfiliado_em'),
        };
    }

    /** Envio pela equipe: grava o aviso na área de cada um e põe na fila o WhatsApp/e-mail, espaçado */
    /** $jaAutorizado: o envio já foi autorizado por outra regra (ex.: Coordenador(a) Jurídico(a) ao publicar no "Jurídico informa") */
    public function enviar(User $quem, array $d, bool $jaAutorizado = false): int
    {
        if (!$jaAutorizado && !$this->podeGerir($quem)) {
            throw new DomainException('Você não está autorizado a enviar avisos aos associados.');
        }
        $tipo = array_key_exists($d['tipo'] ?? '', Notificacao::TIPOS) ? $d['tipo'] : 'expediente';
        $total = 0;
        $atraso = 0;
        Notificacao::$enviarPorFora = false;
        try {
            $this->destinatarios($d['alcance'] ?? 'todos', $d['regional_id'] ?? null, $d['associado_id'] ?? null)
                ->select(['id', 'aviso_whatsapp', 'aviso_email', 'aviso_divulgacoes', 'aviso_app'])->orderBy('id')
                ->chunkById(500, function ($lote) use ($quem, $d, $tipo, &$total, &$atraso) {
                    foreach ($lote as $a) {
                        $n = Notificacao::create(['associado_id' => $a->id, 'titulo' => mb_substr($d['titulo'], 0, 250), 'mensagem' => $d['mensagem'],
                            'tipo' => $tipo, 'link' => $d['link'] ?? null, 'lida' => false, 'enviada_por' => $quem->id]);
                        $canais = $this->canais($a, $tipo);
                        if ($canais) {
                            EnviarAvisoAssociado::dispatch($n->id)->delay(now()->addSeconds($atraso));
                            $atraso += in_array('whatsapp', $canais, true) ? self::SEGUNDOS_ENTRE_WHATSAPP : 1;
                        }
                        $total++;
                    }
                });
        } finally {
            Notificacao::$enviarPorFora = true;
        }
        app(AuditoriaService::class)->registrar('aviso_enviado_associados', ['titulo' => $d['titulo'], 'tipo' => $tipo, 'alcance' => $d['alcance'] ?? 'todos', 'total' => $total], $quem);

        return $total;
    }

    /** Saída por WhatsApp/e-mail de um aviso já gravado (o job chama) */
    public function enviarPorFora(Notificacao $n): void
    {
        $a = $n->associado;
        if (!$a) {
            return;
        }
        $canais = $this->canais($a, $n->tipo ?? 'expediente');
        if (!$canais) {
            return;
        }
        // Notificação no celular (app instalado ou navegador): não depende do n8n
        if (in_array('app', $canais, true) && !$n->app_em) {
            $quem = \App\Models\User::where('associado_id', $a->id)->first();
            // Chamada por vídeo chega na hora, mesmo com o celular em repouso; vale enquanto a sala aceita a entrada
            $urgente = $n->titulo === \App\Services\Video\VideoService::TITULO_CHAMADA ? \App\Services\Video\EncerramentoAutomatico::HORAS_CHAMANDO * 3600 : null;
            if ($quem && app(\App\Services\App\NotificacaoCelular::class)->enviar($quem, $n->titulo, trim(strip_tags((string) $n->mensagem)), $n->link, $urgente) > 0) {
                $n->forceFill(['app_em' => now()])->saveQuietly();
            }
        }
        $canais = array_values(array_diff($canais, ['app']));
        if (!$canais) {
            return;
        }
        $url = config('services.n8n.webhook_comunicado');
        if (blank($url)) {
            Log::info("Aviso #{$n->id} ficou só no sistema: falta N8N_WEBHOOK_COMUNICADO no .env.");

            return;
        }
        $link = $n->link ?: rtrim((string) config('app.url'), '/') . '/dashboard';
        $mensagem = "ASPRA PM/RN – {$n->titulo}\n\n" . trim(strip_tags((string) $n->mensagem)) . "\n\nVeja na sua área: {$link}"
            . "\n\n(Mensagem automática do sistema da ASPRA. Para deixar de receber por aqui, desmarque em Minha Página → Meus avisos.)";

        if (in_array('email', $canais, true) && !$n->email_em && filled($a->contato?->email)) {
            $this->post($url, ['canal' => 'email', 'nome' => $a->nome, 'email' => $a->contato->email, 'titulo' => $n->titulo, 'mensagem' => $mensagem, 'link' => $link]);
            $n->forceFill(['email_em' => now()])->saveQuietly();
        }
        if (in_array('whatsapp', $canais, true) && !$n->whatsapp_em) {
            $telefone = app(AutomacaoService::class)->telefone($a);
            if ($telefone && $telefone !== 'sem telefone') {
                $instancia = \App\Models\Whatsapp\Canal::where('padrao', true)->where('ativo', true)->value('instancia') ?? 'AspraAdm';
                $this->post($url, ['canal' => 'whatsapp', 'nome' => $a->nome, 'numero' => $telefone, 'instancia' => $instancia, 'titulo' => $n->titulo, 'mensagem' => $mensagem, 'link' => $link]);
                $n->forceFill(['whatsapp_em' => now()])->saveQuietly();
            }
        }
    }

    private function post(string $url, array $dados): void
    {
        $resp = Http::timeout(20)->withHeaders(['x-api-key' => (string) config('services.n8n.token')])->post($url, $dados);
        if (!$resp->successful()) {
            throw new RuntimeException("n8n respondeu HTTP {$resp->status()} ao aviso ({$dados['canal']}).");
        }
    }
}
