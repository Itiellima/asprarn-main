<?php

namespace App\Services;

use App\Exceptions\EleicaoException;
use App\Models\Associado;
use App\Models\Eleicao;
use App\Models\EleicaoEleitor;
use App\Models\EleicaoVoto;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Regras da eleição: abrir (congela a lista de eleitores), votar e apurar.
 *
 * Voto secreto: votar() marca o eleitor em eleicao_eleitores e grava o voto em
 * eleicao_votos, na mesma transação, sem nada que ligue um ao outro.
 * Nada aqui pode registrar em log, sessão ou registro de auditoria em quem alguém votou.
 */
class EleicaoService
{
    /** Associados que seriam eleitores se a eleição abrisse agora (situação marcada na eleição) */
    public function eleitoresPrevistos(Eleicao $eleicao): Builder
    {
        $situacoes = $eleicao->situacoes()->pluck('situacoes.id');

        // Sem orderBy aqui: abrir() percorre com chunkById, que precisa ordenar só pelo id
        return Associado::query()
            ->whereHas('situacoes', fn ($q) => $q->whereIn('situacoes.id', $situacoes));
    }

    /** Dos eleitores previstos, os que não têm usuário no sistema (não vão conseguir votar) */
    public function eleitoresSemLogin(Eleicao $eleicao): Builder
    {
        return $this->eleitoresPrevistos($eleicao)
            ->whereNotIn('id', User::whereNotNull('associado_id')->select('associado_id'));
    }

    public function registrar(Eleicao $eleicao, ?User $usuario, string $acao, ?string $detalhes = null): void
    {
        $eleicao->registros()->create([
            'user_id' => $usuario?->id,
            'acao' => $acao,
            'detalhes' => $detalhes,
        ]);
    }

    /**
     * Abre a eleição: congela a lista de eleitores e registra a zerésima.
     * Depois disso nada mais pode ser editado.
     */
    public function abrir(Eleicao $eleicao, User $usuario): void
    {
        DB::transaction(function () use ($eleicao, $usuario) {
            $eleicao = Eleicao::whereKey($eleicao->id)->lockForUpdate()->firstOrFail();

            if (!$eleicao->emRascunho()) {
                throw new EleicaoException('Esta eleição já foi aberta.');
            }
            if ($eleicao->candidatos()->doesntExist()) {
                throw new EleicaoException('Cadastre pelo menos um candidato antes de abrir.');
            }
            if ($eleicao->situacoes()->doesntExist()) {
                throw new EleicaoException('Marque quais situações podem votar antes de abrir.');
            }
            if ($eleicao->fim->isPast()) {
                throw new EleicaoException('O fim da votação já passou. Ajuste o prazo antes de abrir.');
            }

            $agora = now();
            $total = 0;

            $this->eleitoresPrevistos($eleicao)
                ->select(['id', 'nome'])
                ->chunkById(500, function ($associados) use ($eleicao, &$total) {
                    EleicaoEleitor::insert($associados->map(fn ($associado) => [
                        'eleicao_id' => $eleicao->id,
                        'associado_id' => $associado->id,
                        'nome' => $associado->nome,
                    ])->all());

                    $total += $associados->count();
                });

            if ($total === 0) {
                throw new EleicaoException('Nenhum associado tem as situações marcadas. Não há eleitores.');
            }

            // Zerésima: a urna começa vazia (conferido no banco, não presumido)
            $votosNaUrna = $eleicao->votos()->count();
            if ($votosNaUrna !== 0) {
                throw new EleicaoException('A urna não está vazia. Abertura cancelada.');
            }

            $eleicao->forceFill(['status' => Eleicao::ABERTA, 'aberta_em' => $agora])->save();

            $candidatos = $eleicao->candidatos()->pluck('nome')->implode(', ');
            $this->registrar($eleicao, $usuario, 'abertura', sprintf(
                'Zerésima: %d votos na urna. Lista de eleitores congelada com %d associados. Candidatos: %s.',
                $votosNaUrna, $total, $candidatos
            ));
        });
    }

    /**
     * Registra o voto. Lança EleicaoException se fora do prazo, se o associado não está na
     * lista ou se já votou. A marcação "votou" e o voto entram juntos ou nenhum entra.
     */
    public function votar(Eleicao $eleicao, int $associadoId, int $candidatoId): EleicaoEleitor
    {
        return DB::transaction(function () use ($eleicao, $associadoId, $candidatoId) {
            // Trava compartilhada: vários votos ao mesmo tempo, mas a apuração espera eles terminarem
            $eleicao = Eleicao::whereKey($eleicao->id)->sharedLock()->firstOrFail();

            if (!$eleicao->recebendoVotos()) {
                throw new EleicaoException('Esta eleição não está recebendo votos agora.');
            }

            if ($eleicao->candidatos()->whereKey($candidatoId)->doesntExist()) {
                throw new EleicaoException('Candidato inválido.');
            }

            $eleitor = EleicaoEleitor::where('eleicao_id', $eleicao->id)
                ->where('associado_id', $associadoId)
                ->first();

            if (!$eleitor) {
                throw new EleicaoException('Você não está na lista de eleitores desta eleição.');
            }

            // Atualização condicional: só marca se ainda não votou. Com dois cliques ao mesmo
            // tempo, só uma das requisições consegue (a outra afeta 0 linhas).
            $marcou = EleicaoEleitor::whereKey($eleitor->id)
                ->whereNull('votou_em')
                ->update(['votou_em' => now()]);

            if ($marcou !== 1) {
                throw new EleicaoException('Você já votou nesta eleição.');
            }

            $voto = new EleicaoVoto(['candidato_id' => $candidatoId]);
            $voto->eleicao_id = $eleicao->id;
            $voto->save();

            return $eleitor->refresh();
        });
    }

    /**
     * Apura depois do fim do prazo: confere votos x votantes, congela o resultado
     * e gera o código de verificação da ata.
     */
    public function apurar(Eleicao $eleicao, User $usuario): void
    {
        $divergencia = DB::transaction(function () use ($eleicao, $usuario) {
            $eleicao = Eleicao::whereKey($eleicao->id)->lockForUpdate()->firstOrFail();

            if (!$eleicao->aguardandoApuracao()) {
                throw new EleicaoException($eleicao->apurada()
                    ? 'Esta eleição já foi apurada.'
                    : 'A apuração só pode ser feita depois do fim da votação.');
            }

            $resultado = $this->contar($eleicao);

            // Conferência: cada votante deixou exatamente um voto na urna
            if ($resultado['votos'] !== $resultado['votantes']) {
                return sprintf(
                    'Apuração bloqueada: %d votos na urna para %d eleitores marcados como votantes.',
                    $resultado['votos'], $resultado['votantes']
                );
            }

            $eleicao->forceFill([
                'status' => Eleicao::APURADA,
                'apurada_em' => now(),
                'resultado' => $resultado,
            ]);
            $eleicao->hash_apuracao = $this->hash($eleicao);
            $eleicao->save();

            $this->registrar($eleicao, $usuario, 'apuracao', sprintf(
                'Votantes: %d de %d. Código de verificação: %s.',
                $resultado['votantes'], $resultado['eleitores'], $eleicao->hash_apuracao
            ));

            return null;
        });

        // Registrado fora da transação, para o registro ficar mesmo com a apuração bloqueada
        if ($divergencia !== null) {
            $this->registrar($eleicao, $usuario, 'divergencia', $divergencia);

            throw new EleicaoException('Divergência entre votos e votantes. A apuração foi bloqueada e registrada.');
        }
    }

    /**
     * Cancela a eleição aberta ou apurada. Nada é apagado: lista, urna e registros ficam.
     * Antes da apuração, os votos nunca são contados (ninguém fica sabendo quem estava ganhando).
     * Depois da apuração, é uma anulação: o resultado fica guardado, marcado como anulado.
     */
    public function cancelar(Eleicao $eleicao, User $usuario, string $motivo): void
    {
        DB::transaction(function () use ($eleicao, $usuario, $motivo) {
            $eleicao = Eleicao::whereKey($eleicao->id)->lockForUpdate()->firstOrFail();

            if (!$eleicao->podeCancelar()) {
                throw new EleicaoException($eleicao->emRascunho()
                    ? 'Eleição em rascunho não é cancelada: exclua o rascunho.'
                    : 'Esta eleição já foi cancelada.');
            }

            $anulacao = $eleicao->apurada();

            $eleicao->forceFill([
                'status' => Eleicao::CANCELADA,
                'cancelada_em' => now(),
                'cancelada_por' => $usuario->id,
                'motivo_cancelamento' => $motivo,
            ])->save();

            // Só a participação, nunca a contagem por candidato
            $detalhes = $anulacao
                ? 'Eleição anulada depois da apuração. Motivo: ' . $motivo
                : sprintf(
                    'Eleição cancelada antes da apuração; os votos não foram contados. Votantes até o cancelamento: %d de %d. Motivo: %s',
                    $eleicao->eleitores()->whereNotNull('votou_em')->count(),
                    $eleicao->eleitores()->count(),
                    $motivo
                );

            $this->registrar($eleicao, $usuario, $anulacao ? 'anulacao' : 'cancelamento', $detalhes);
        });
    }

    /**
     * Confere se o resultado guardado ainda bate com a urna e com o código da ata.
     * Detecta voto incluído ou removido no banco depois da apuração.
     */
    public function integra(Eleicao $eleicao): bool
    {
        if (!$eleicao->temResultado()) {
            return false;
        }

        return $this->contar($eleicao) === $eleicao->resultado
            && hash_equals((string) $eleicao->hash_apuracao, $this->hash($eleicao));
    }

    /** Contagem direto do banco */
    private function contar(Eleicao $eleicao): array
    {
        $votosPorCandidato = $eleicao->votos()
            ->select('candidato_id', DB::raw('COUNT(*) as total'))
            ->groupBy('candidato_id')
            ->pluck('total', 'candidato_id');

        $candidatos = $eleicao->candidatos()->get(['id', 'nome'])
            ->map(fn ($candidato) => [
                'id' => $candidato->id,
                'nome' => $candidato->nome,
                'votos' => (int) ($votosPorCandidato[$candidato->id] ?? 0),
            ])
            ->sortBy([['votos', 'desc'], ['nome', 'asc']])
            ->values()
            ->all();

        $eleitores = $eleicao->eleitores()->count();
        $votantes = $eleicao->eleitores()->whereNotNull('votou_em')->count();

        return [
            'eleitores' => $eleitores,
            'votantes' => $votantes,
            'abstencoes' => $eleitores - $votantes,
            'votos' => (int) $votosPorCandidato->sum(),
            'candidatos' => $candidatos,
        ];
    }

    /** SHA-256 dos dados da ata. Qualquer mudança no resultado ou nas datas muda o código. */
    private function hash(Eleicao $eleicao): string
    {
        return hash('sha256', json_encode([
            'eleicao' => $eleicao->id,
            'titulo' => $eleicao->titulo,
            'cargo' => $eleicao->cargo,
            'inicio' => $eleicao->inicio->toIso8601String(),
            'fim' => $eleicao->fim->toIso8601String(),
            'aberta_em' => $eleicao->aberta_em?->toIso8601String(),
            'apurada_em' => $eleicao->apurada_em?->toIso8601String(),
            'resultado' => $eleicao->resultado,
        ], JSON_UNESCAPED_UNICODE));
    }
}
