<?php

namespace App\Jobs;

use App\Models\PushInscricao;
use App\Models\Reuniao\Reuniao;
use App\Models\User;
use App\Services\App\NotificacaoCelular;
use App\Services\Avisos\AvisoService;
use App\Services\Plantao\PlantaoService;
use App\Services\Video\ReuniaoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Notificação no celular (de quem ativou) sobre a reunião por vídeo: quando ela começa, a todos os convidados com conta
 * que ainda não entraram; no convite, a quem não tem ficha de associado (o associado recebe pelos avisos dele).
 */
class AvisarReuniaoNoCelular implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** É na hora: se falhar, não adianta repetir depois */
    public int $tries = 1;

    /** Segundos que o aviso de início espera um celular sem internet */
    public const VALIDADE_INICIO = 1800;

    /** @param int|null $convidadoId preenchido no convite; vazio quando a reunião começa */
    public function __construct(public int $reuniaoId, public ?int $convidadoId = null)
    {
        $this->afterCommit();
    }

    public function handle(ReuniaoService $reunioes, NotificacaoCelular $celular, AvisoService $avisos): void
    {
        $r = Reuniao::find($this->reuniaoId);
        if (!$r || $r->encerrada()) {
            return;
        }
        $chamando = $reunioes->chamando()->whereKey($r->id)->exists();
        if (!$this->convidadoId && !$chamando) {
            return;
        }
        // Aparece na tela bloqueada: o assunto do Jurídico e o nome do profissional de saúde não vão
        $nome = $r->sigilosa() ? '' : " \"{$r->titulo}\"";
        if ($this->convidadoId) {
            $titulo = 'Convite para reunião por vídeo';
            $texto = "Você foi convidado(a) para a reunião{$nome}" . ($chamando ? ', que já começou. Toque para entrar.'
                : ($r->inicio_previsto ? ' em ' . $r->inicio_previsto->format('d/m/Y \à\s H:i') : '') . '.');
        } else {
            $titulo = $r->privada() ? 'Seu atendimento por vídeo começou' : 'A reunião por vídeo começou';
            $texto = $r->privada() ? 'Toque para entrar.' : "A reunião{$nome} já começou. Toque para entrar.";
        }

        User::with('associado')->whereIn('id', PushInscricao::select('user_id'))
            ->whereIn('id', $r->participantes()->where('status', 'convidado')->whereNotNull('user_id')
                ->when($this->convidadoId, fn ($q, $id) => $q->where('user_id', $id))->select('user_id'))->get()
            // O associado que desligou os avisos no celular continua sem receber
            ->filter(fn (User $u) => !$u->associado || $u->hasAnyRole(PlantaoService::PERFIS_EQUIPE) || in_array('app', $avisos->canais($u->associado), true))
            ->each(fn (User $u) => $celular->enviar($u, $titulo, $texto, route('reuniao.sala', $r->codigo), $chamando ? self::VALIDADE_INICIO : null));
    }
}
