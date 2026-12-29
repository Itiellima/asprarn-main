<?php

namespace App\Services\Video;

use App\Models\Reuniao\Reuniao;
use App\Models\User;
use App\Models\Video\Sala;
use App\Services\AuditoriaService;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Exclusão das gravações de videoatendimentos e reuniões. Sai só o vídeo: o atendimento, a reunião, a ata e as votações
 * continuam, e a gravação aparece como excluída (quando, por quem e por quê). Não há como desfazer.
 */
class GravacaoService
{
    public function __construct(private AuditoriaService $auditoria)
    {
    }

    /** Só a Presidência; no atendimento privado com conveniado, só o profissional que marcou (a ASPRA não tem acesso a ele) */
    public function podeExcluir(User $u, Sala|Reuniao $de): bool
    {
        if ($de instanceof Reuniao && $de->privada()) {
            return $de->criada_por === $u->id;
        }

        return $u->hasAnyRole(['presidente', 'presidente_deliberativo']);
    }

    /** O começo do vídeo ainda está no armazenamento? Sem a primeira parte ele não abre */
    public function existe(Sala|Reuniao $de, int $n): bool
    {
        $partes = $de->partesDaGravacao($n);

        return $partes && Storage::disk(VideoService::DISCO)->exists($de->gravacao_arquivo . '/' . VideoService::nomeParte($partes[0]));
    }

    /** Apaga a gravação nº $n. Serve também para dar baixa na que já não está no armazenamento */
    public function excluir(User $u, Sala|Reuniao $de, int $n, string $motivo): void
    {
        if (!$this->podeExcluir($u, $de)) {
            throw new DomainException('Você não pode excluir esta gravação.');
        }

        DB::transaction(function () use ($u, $de, $n, $motivo) {
            $atual = $de->newQuery()->lockForUpdate()->findOrFail($de->getKey());
            if ($atual->aceitaTrecho() || $atual->gravacao === 'pedida') {
                throw new DomainException('A gravação ainda está sendo feita. Pare a gravação e tente de novo depois de 1 minuto.');
            }
            $partes = $atual->partesDaGravacao($n);
            if (!$partes) {
                throw new DomainException('Esta gravação não existe ou já foi excluída.');
            }

            $disco = Storage::disk(VideoService::DISCO);
            $tamanhos = [];
            foreach ($disco->listContents($atual->gravacao_arquivo) as $item) {
                if ($item->isFile()) {
                    $tamanhos[basename($item->path())] = (int) $item->fileSize();
                }
            }
            $nomes = array_map(VideoService::nomeParte(...), $partes);
            $achados = array_values(array_intersect($nomes, array_keys($tamanhos)));
            if ($achados && !$disco->delete(array_map(fn ($a) => $atual->gravacao_arquivo . '/' . $a, $achados))) {
                throw new DomainException('Não foi possível apagar o vídeo no armazenamento. Tente de novo.');
            }

            $lista = $atual->gravacoesSalvas();
            $lista[$n - 1] += ['excluida_em' => now()->toDateTimeString(), 'excluida_por' => $u->name, 'motivo' => $motivo];
            $atual->update(['gravacoes' => $lista, 'gravacao_bytes' => array_sum(array_diff_key($tamanhos, array_flip($nomes)))]);

            $this->auditoria->registrar('gravacao_excluida', [
                'recurso_tipo' => class_basename($atual), 'recurso_id' => $atual->getKey(),
                'recurso_descricao' => mb_substr("Gravação {$n}: " . $atual->descricaoAuditoria(), 0, 250),
                'antes' => ['partes' => count($partes), 'encontradas' => count($achados), 'bytes' => array_sum(array_intersect_key($tamanhos, array_flip($nomes)))],
                'depois' => ['motivo' => $motivo],
            ], $u);
        });
        $de->refresh();
    }

    /** Espaço das gravações guardadas, em bytes */
    public function uso(): array
    {
        return ['atendimentos' => (int) Sala::sum('gravacao_bytes'), 'reunioes' => (int) Reuniao::sum('gravacao_bytes')];
    }
}
