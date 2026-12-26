<?php

namespace App\Services;

use App\Models\Associado;
use App\Models\MovimentacaoAssociado;
use App\Models\Situacao;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Filiações, desfiliações e refiliações, e o relatório por dia, semana, mês e ano.
 *
 * Quem está fora do quadro tem o campo fixo associados.desfiliado_em preenchido.
 * A situação DESFILIADO é só a etiqueta visível (marcada e desmarcada junto): o sistema não
 * depende dela, porque situações são cadastros livres e podem ser renomeadas ou apagadas.
 * "INATIVO" não é usado para isso: na ASPRA ele também marca o militar da reserva ou reformado
 * (decisão do presidente em 24/12/2026). A situação militar tem campo próprio (associados.situacao_militar).
 */
class MovimentacaoAssociadoService
{
    public const AGRUPAMENTOS = ['dia' => 'Dia', 'semana' => 'Semana', 'mes' => 'Mês', 'ano' => 'Ano'];

    /** Etiqueta marcada em quem sai do quadro. Só para exibição. */
    public const SITUACAO_ETIQUETA = 'DESFILIADO';

    public function estaDesfiliado(Associado $associado): bool
    {
        return $associado->desfiliado_em !== null;
    }

    /** Id da etiqueta DESFILIADO (criada na primeira desfiliação, se ainda não existir) */
    private function etiquetaId(): int
    {
        return Situacao::query()->whereRaw('LOWER(TRIM(nome)) = ?', [mb_strtolower(self::SITUACAO_ETIQUETA)])->value('id')
            ?? Situacao::create(['nome' => self::SITUACAO_ETIQUETA])->id;
    }

    // ------------------------------------------------------------------ conferência da carga inicial

    /** Desfiliações da carga inicial (situação INATIVO) que a ASPRA ainda precisa conferir */
    public function paraConferir()
    {
        return MovimentacaoAssociado::with(['associado' => fn ($q) => $q->withoutGlobalScope('regional')->with('situacoes')])
            ->where('conferir', true)->where('tipo', MovimentacaoAssociado::DESFILIACAO)
            ->orderBy('id');
    }

    /** Era mesmo desfiliado: confirma e troca a etiqueta para DESFILIADO */
    public function confirmarDesfiliacao(MovimentacaoAssociado $mov, User $usuario, ?string $motivo = null): void
    {
        $this->exigirAConferir($mov);

        DB::transaction(function () use ($mov, $usuario, $motivo) {
            $mov->forceFill(['conferir' => false, 'conferido_em' => now(), 'conferido_por' => $usuario->id,
                'motivo' => $motivo ?: $mov->motivo])->save();
            $associado = Associado::withoutGlobalScope('regional')->findOrFail($mov->associado_id);
            $associado->situacoes()->syncWithoutDetaching([$this->etiquetaId()]);
        });

        app(\App\Services\AuditoriaService::class)->registrar('desfiliacao_conferida', [
            'recurso_tipo' => 'Associado', 'recurso_id' => $mov->associado_id,
            'recurso_descricao' => 'Desfiliação da carga inicial confirmada: ' . ($mov->associado?->nome ?? $mov->associado_id),
        ], $usuario);
    }

    /**
     * Não era desfiliado (é militar da reserva ou reformado, ou ainda ativo na associação):
     * volta ao quadro, apaga a desfiliação lançada pela carga inicial e registra a situação militar.
     */
    public function manterNoQuadro(MovimentacaoAssociado $mov, ?string $situacaoMilitar, User $usuario): void
    {
        $this->exigirAConferir($mov);
        if ($situacaoMilitar !== null && !array_key_exists($situacaoMilitar, \App\Support\Opcoes::de('situacao_militar'))) {
            throw new \DomainException('Situação militar inválida.');
        }

        $associado = Associado::withoutGlobalScope('regional')->findOrFail($mov->associado_id);
        $copia = $mov->only(['id', 'data', 'motivo', 'observacao']);

        DB::transaction(function () use ($mov, $associado, $situacaoMilitar) {
            $outra = MovimentacaoAssociado::where('associado_id', $associado->id)->where('tipo', MovimentacaoAssociado::DESFILIACAO)
                ->whereKeyNot($mov->id)->exists();
            $mov->delete();

            $dados = ['situacao_militar' => $situacaoMilitar ?? $associado->situacao_militar];
            if (!$outra) {
                $dados['desfiliado_em'] = null; // a única desfiliação era a da carga inicial
            }
            $associado->forceFill($dados)->save();
        });

        app(\App\Services\AuditoriaService::class)->registrar('desfiliacao_conferida', [
            'recurso_tipo' => 'Associado', 'recurso_id' => $associado->id,
            'recurso_descricao' => "Não era desfiliado (carga inicial desfeita): {$associado->nome}"
                . ($situacaoMilitar ? ' · ' . \App\Support\Opcoes::rotulo('situacao_militar', $situacaoMilitar) : ''),
            'antes' => ['desfiliacao' => $copia],
        ], $usuario);
    }

    private function exigirAConferir(MovimentacaoAssociado $mov): void
    {
        if (!$mov->conferir) {
            throw new \DomainException('Este registro já foi conferido.');
        }
    }

    public function registrar(Associado $associado, string $tipo, $data, ?string $motivo = null, ?string $observacao = null, string $origem = 'manual', ?User $usuario = null): MovimentacaoAssociado
    {
        return MovimentacaoAssociado::create([
            'associado_id' => $associado->id,
            'tipo' => $tipo,
            'data' => Carbon::parse($data)->toDateString(),
            'motivo' => $motivo,
            'observacao' => $observacao,
            'origem' => $origem,
            'regional_id' => $associado->regional_id,
            'user_id' => ($usuario ?? Auth::user())?->id,
        ]);
    }

    /**
     * Desfilia: preenche desfiliado_em, marca a etiqueta INATIVO, registra a movimentação
     * e anota no histórico de situações do associado.
     */
    public function desfiliar(Associado $associado, string $data, string $motivo, ?string $observacao, ?User $usuario = null): void
    {
        $data = Carbon::parse($data)->toDateString();

        DB::transaction(function () use ($associado, $data, $motivo, $observacao, $usuario) {
            $associado->forceFill(['desfiliado_em' => $data])->save();

            $associado->situacoes()->syncWithoutDetaching([$this->etiquetaId()]);

            $this->registrar($associado, MovimentacaoAssociado::DESFILIACAO, $data, $motivo, $observacao, 'manual', $usuario);

            $associado->historicoSituacoes()->create([
                'situacao' => 'Desfiliado',
                'observacao' => mb_substr(trim($motivo . ($observacao ? " – {$observacao}" : '')), 0, 200),
                'data_inicio' => $data,
            ]);
        });
    }

    /** Refilia: volta ao quadro, tira a etiqueta INATIVO e registra a refiliação */
    public function refiliar(Associado $associado, string $data, ?string $observacao, ?User $usuario = null): void
    {
        $data = Carbon::parse($data)->toDateString();

        DB::transaction(function () use ($associado, $data, $observacao, $usuario) {
            $associado->forceFill(['desfiliado_em' => null])->save();

            $associado->situacoes()->detach($this->etiquetaId());
            // Refiliou: se a desfiliação ainda estava em conferência, não há mais o que conferir
            MovimentacaoAssociado::where('associado_id', $associado->id)->where('conferir', true)
                ->update(['conferir' => false, 'conferido_em' => now(), 'conferido_por' => $usuario?->id]);

            $this->registrar($associado, MovimentacaoAssociado::REFILIACAO, $data, null, $observacao, 'manual', $usuario);

            $associado->historicoSituacoes()->create([
                'situacao' => 'Refiliado',
                'observacao' => $observacao ? mb_substr($observacao, 0, 200) : null,
                'data_inicio' => $data,
            ]);
        });
    }

    /** Última desfiliação registrada (para mostrar data e motivo na ficha) */
    public function ultimaDesfiliacao(Associado $associado): ?MovimentacaoAssociado
    {
        return MovimentacaoAssociado::where('associado_id', $associado->id)
            ->where('tipo', MovimentacaoAssociado::DESFILIACAO)
            ->latest('data')->latest('id')
            ->first();
    }

    /**
     * Relatório: filiações, desfiliações e saldo agrupados por período.
     *
     * @return array{periodos: Collection, totais: array, motivos: Collection, regionais: Collection}
     */
    public function relatorio(Carbon $de, Carbon $ate, string $agrupar, ?int $regionalId = null, ?string $motivo = null): array
    {
        $movimentos = MovimentacaoAssociado::query()
            ->with('regional:id,nome')
            ->whereDate('data', '>=', $de->toDateString())
            ->whereDate('data', '<=', $ate->toDateString())
            ->when($regionalId, fn ($q) => $q->where('regional_id', $regionalId))
            ->when($motivo, fn ($q) => $q->where(fn ($q) => $q->where('tipo', '!=', MovimentacaoAssociado::DESFILIACAO)->orWhere('motivo', $motivo)))
            ->get(['id', 'tipo', 'data', 'motivo', 'regional_id']);

        // Todos os períodos do intervalo, inclusive os sem movimento (o gráfico não pula meses)
        $periodos = collect();
        foreach ($this->chavesDoIntervalo($de, $ate, $agrupar) as $chave => $rotulo) {
            $periodos[$chave] = ['rotulo' => $rotulo, 'filiacoes' => 0, 'desfiliacoes' => 0, 'refiliacoes' => 0];
        }

        foreach ($movimentos as $m) {
            $chave = $this->chave($m->data, $agrupar);
            if (!$periodos->has($chave)) {
                continue;
            }
            $linha = $periodos[$chave];
            $campo = match ($m->tipo) {
                MovimentacaoAssociado::FILIACAO => 'filiacoes',
                MovimentacaoAssociado::DESFILIACAO => 'desfiliacoes',
                default => 'refiliacoes',
            };
            $linha[$campo]++;
            $periodos[$chave] = $linha;
        }

        $periodos = $periodos->map(fn ($p) => $p + ['saldo' => $p['filiacoes'] + $p['refiliacoes'] - $p['desfiliacoes']]);

        $desfiliacoes = $movimentos->where('tipo', MovimentacaoAssociado::DESFILIACAO);

        return [
            'periodos' => $periodos,
            'totais' => [
                'filiacoes' => $movimentos->where('tipo', MovimentacaoAssociado::FILIACAO)->count(),
                'desfiliacoes' => $desfiliacoes->count(),
                'refiliacoes' => $movimentos->where('tipo', MovimentacaoAssociado::REFILIACAO)->count(),
                'saldo' => $periodos->sum('saldo'),
            ],
            'motivos' => $desfiliacoes->countBy(fn ($m) => $m->motivo ?: 'Não informado')->sortDesc(),
            'regionais' => $movimentos->groupBy(fn ($m) => $m->regional?->nome ?? 'Sem regional')->map(fn ($g) => [
                'filiacoes' => $g->where('tipo', MovimentacaoAssociado::FILIACAO)->count(),
                'desfiliacoes' => $g->where('tipo', MovimentacaoAssociado::DESFILIACAO)->count(),
            ])->sortKeys(),
        ];
    }

    /** Associados no quadro hoje (não desfiliados) */
    public function quadroAtual(?int $regionalId = null): int
    {
        return Associado::withoutGlobalScope('regional')
            ->when($regionalId, fn ($q) => $q->where('regional_id', $regionalId))
            ->whereNull('desfiliado_em')
            ->count();
    }

    private function chave(Carbon $data, string $agrupar): string
    {
        return match ($agrupar) {
            'dia' => $data->format('Y-m-d'),
            'semana' => $data->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d'),
            'ano' => $data->format('Y'),
            default => $data->format('Y-m'),
        };
    }

    /** @return array<string, string> chave => rótulo, do início ao fim do intervalo */
    private function chavesDoIntervalo(Carbon $de, Carbon $ate, string $agrupar): array
    {
        $meses = [1 => 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
        $chaves = [];
        $cursor = match ($agrupar) {
            'dia' => $de->copy()->startOfDay(),
            'semana' => $de->copy()->startOfWeek(Carbon::MONDAY),
            'ano' => $de->copy()->startOfYear(),
            default => $de->copy()->startOfMonth(),
        };

        while ($cursor->lessThanOrEqualTo($ate) && count($chaves) < 1000) {
            $chave = $this->chave($cursor, $agrupar);
            $chaves[$chave] = match ($agrupar) {
                'dia' => $cursor->format('d/m/Y'),
                'semana' => $cursor->format('d/m') . ' a ' . $cursor->copy()->addDays(6)->format('d/m/Y'),
                'ano' => $cursor->format('Y'),
                default => $meses[(int) $cursor->format('n')] . '/' . $cursor->format('Y'),
            };
            $cursor = match ($agrupar) {
                'dia' => $cursor->addDay(),
                'semana' => $cursor->addWeek(),
                'ano' => $cursor->addYear(),
                default => $cursor->addMonthNoOverflow(),
            };
        }

        return $chaves;
    }
}
