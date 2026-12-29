<?php

namespace App\Services\Video;

use App\Models\Reuniao\Reuniao;
use App\Models\Video\Sala;
use Illuminate\Support\Facades\DB;

/**
 * Encerra as chamadas que ficaram vazias (página fechada, internet caída). As páginas dão sinal de vida a cada poucos
 * segundos; o fim registrado é o do último sinal, não o da limpeza. Reunião ampla (link ou servidor externo) fica de
 * fora: a pessoa pode estar na chamada com a página do sistema fechada.
 */
class EncerramentoAutomatico
{
    public const MINUTOS_VAZIO = 5;

    public const MINUTOS_SOZINHO = 10;

    public const HORAS_CHAMANDO = 24;

    public const MINUTOS_REUNIAO_VAZIA = 15;

    public function __construct(private VideoService $video, private ReuniaoService $reunioes)
    {
    }

    /** @return array{atendimentos: int, reunioes: int} */
    public function executar(): array
    {
        // Uma chamada com erro não impede as outras
        $contar = fn ($ids, string $metodo) => $ids->filter(fn ($id) => rescue(fn () => $this->{$metodo}($id), false))->count();

        return [
            'atendimentos' => $contar(Sala::whereIn('status', ['chamando', 'em_andamento'])->pluck('id'), 'atendimento'),
            'reunioes' => $contar(Reuniao::where('status', 'aberta')->where('modo', 'sistema')->pluck('id'), 'reuniao'),
        ];
    }

    private function atendimento(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $s = Sala::lockForUpdate()->find($id);
            if ($s?->status === 'chamando') {
                if ($s->entrou_espera_em?->gt(now()->subHours(self::HORAS_CHAMANDO))) {
                    return false;
                }
                $this->video->encerrarVazia($s, now(), 'o associado não entrou em ' . self::HORAS_CHAMANDO . ' horas');

                return true;
            }
            if ($s?->status !== 'em_andamento') {
                return false;
            }
            $sinais = [$s->ultimoSinal('associado'), $s->ultimoSinal('atendente')];
            if (max($sinais)->lt(now()->subMinutes(self::MINUTOS_VAZIO))) {
                $motivo = 'ninguém na chamada';
            } elseif (min($sinais)->lt(now()->subMinutes(self::MINUTOS_SOZINHO))) {
                $motivo = 'só uma pessoa na chamada';
            } else {
                return false;
            }
            // O atendimento durou enquanto os dois estavam na chamada (as salas antigas não têm o sinal de quem atende)
            $this->video->encerrarVazia($s, $s->visto_atendente_em ? min($sinais) : max($sinais), $motivo);

            return true;
        });
    }

    private function reuniao(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $r = Reuniao::lockForUpdate()->find($id);
            if ($r?->status !== 'aberta') {
                return false;
            }
            // Quem aguarda na sala de espera também conta. Ao sair, visto_em recua: vale o maior entre os dois
            $fim = $r->participantes()->whereIn('status', ['admitido', 'espera'])->get()
                ->flatMap(fn ($p) => [$p->visto_em, $p->saiu_em])->push($r->aberta_em)->filter()->max() ?? $r->created_at;
            // Quem entrou antes da hora só para testar não encerra a reunião marcada
            if (max($fim, $r->inicio_previsto ?? $fim)->gt(now()->subMinutes(self::MINUTOS_REUNIAO_VAZIA))) {
                return false;
            }
            $this->reunioes->encerrar(null, $r, $fim);

            return true;
        });
    }
}
