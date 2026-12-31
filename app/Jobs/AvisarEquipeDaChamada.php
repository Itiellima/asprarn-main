<?php

namespace App\Jobs;

use App\Models\PushInscricao;
use App\Models\User;
use App\Models\Video\Sala;
use App\Services\App\NotificacaoCelular;
use App\Services\Video\VideoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Um associado entrou na sala de espera: avisa no celular quem atende aquele setor e ativou as notificações */
class AvisarEquipeDaChamada implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Chamada é na hora: se falhar, não adianta repetir depois */
    public int $tries = 1;

    /** Segundos que a notificação espera um celular sem internet */
    public const VALIDADE = 120;

    public function __construct(public int $salaId)
    {
        $this->afterCommit();
    }

    public function handle(VideoService $video, NotificacaoCelular $celular): void
    {
        $s = Sala::find($this->salaId);
        if (!$s || !$video->filaViva($s->area)->contains('id', $s->id)) {
            return; // já foi atendido ou saiu da fila
        }
        // Sem o nome nem o assunto: a notificação aparece na tela bloqueada
        User::whereIn('id', PushInscricao::select('user_id'))->where('id', '!=', $s->user_id)->get()
            ->filter(fn (User $u) => $video->podeAtender($u, $s->area))
            ->each(fn (User $u) => $celular->enviar($u, 'Chamada por vídeo – ' . $video->nomeArea($s->area),
                'Um associado está na sala de espera. Toque para atender.', route('video.painel'), self::VALIDADE));
    }
}
