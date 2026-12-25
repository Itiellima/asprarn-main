<?php

namespace App\Http\Controllers\Admin\Gestao;

use App\Http\Controllers\Controller;
use App\Models\MovimentacaoAssociado;
use App\Models\Regional;
use App\Services\AuditoriaService;
use App\Services\MovimentacaoAssociadoService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Relatório de filiações e desfiliações por dia, semana, mês ou ano.
 * Usuário de regional vê só a própria regional.
 */
class MovimentacaoAssociadosController extends Controller
{
    public function index(Request $request, MovimentacaoAssociadoService $servico)
    {
        [$de, $ate, $agrupar, $regionalId, $motivo] = $this->filtros($request);

        $relatorio = $servico->relatorio($de, $ate, $agrupar, $regionalId, $motivo);

        $desfiliacoes = MovimentacaoAssociado::query()
            ->with(['associado:id,nome,cpf', 'regional:id,nome', 'usuario:id,name'])
            ->where('tipo', MovimentacaoAssociado::DESFILIACAO)
            ->whereDate('data', '>=', $de->toDateString())
            ->whereDate('data', '<=', $ate->toDateString())
            ->when($regionalId, fn ($q) => $q->where('regional_id', $regionalId))
            ->when($motivo, fn ($q) => $q->where('motivo', $motivo))
            ->orderByDesc('data')
            ->paginate(25)
            ->withQueryString();

        $restrita = $request->user()->regionalRestrita();

        return view('relatorios.movimentacao', [
            'relatorio' => $relatorio,
            'desfiliacoes' => $desfiliacoes,
            'de' => $de,
            'ate' => $ate,
            'agrupar' => $agrupar,
            'regionalId' => $regionalId,
            'motivo' => $motivo,
            'regionais' => $restrita ? Regional::whereKey($restrita)->get() : Regional::orderByDesc('matriz')->orderBy('nome')->get(),
            'restrita' => $restrita !== null,
            'motivos' => \App\Support\Opcoes::rotulos('motivo_desfiliacao'),
            'quadro' => $servico->quadroAtual($regionalId),
        ]);
    }

    public function exportar(Request $request, MovimentacaoAssociadoService $servico, AuditoriaService $auditoria): StreamedResponse
    {
        [$de, $ate, $agrupar, $regionalId, $motivo] = $this->filtros($request);

        $auditoria->registrar('exportou', ['recurso_tipo' => 'MovimentacaoAssociado', 'recurso_descricao' => 'Exportou o relatório de filiações e desfiliações']);

        $movimentos = MovimentacaoAssociado::query()
            ->with(['associado:id,nome,cpf,matricula', 'regional:id,nome'])
            ->whereDate('data', '>=', $de->toDateString())
            ->whereDate('data', '<=', $ate->toDateString())
            ->when($regionalId, fn ($q) => $q->where('regional_id', $regionalId))
            ->when($motivo, fn ($q) => $q->where(fn ($q) => $q->where('tipo', '!=', MovimentacaoAssociado::DESFILIACAO)->orWhere('motivo', $motivo)))
            ->orderBy('data');

        $relatorio = $servico->relatorio($de, $ate, $agrupar, $regionalId, $motivo);

        return response()->streamDownload(function () use ($movimentos, $relatorio, $agrupar) {
            $saida = fopen('php://output', 'w');
            fwrite($saida, "\xEF\xBB\xBF");

            fputcsv($saida, ['Resumo por ' . MovimentacaoAssociadoService::AGRUPAMENTOS[$agrupar]], ';');
            fputcsv($saida, ['Período', 'Filiações', 'Desfiliações', 'Refiliações', 'Saldo'], ';');
            foreach ($relatorio['periodos'] as $p) {
                fputcsv($saida, [$p['rotulo'], $p['filiacoes'], $p['desfiliacoes'], $p['refiliacoes'], $p['saldo']], ';');
            }

            fputcsv($saida, [], ';');
            fputcsv($saida, ['Data', 'Tipo', 'Associado', 'Matrícula', 'Regional', 'Motivo', 'Observação'], ';');
            $movimentos->chunk(500, function ($lote) use ($saida) {
                foreach ($lote as $m) {
                    fputcsv($saida, [
                        $m->data->format('d/m/Y'), $m->tipoDescricao(), $m->associado?->nome, $m->associado?->matricula,
                        $m->regional?->nome, $m->motivo, $m->observacao,
                    ], ';');
                }
            });

            fclose($saida);
        }, 'filiacoes_desfiliacoes_' . $de->format('Y-m-d') . '_a_' . $ate->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filtros(Request $request): array
    {
        $agrupar = array_key_exists($request->input('agrupar'), MovimentacaoAssociadoService::AGRUPAMENTOS) ? $request->input('agrupar') : 'mes';

        $padraoDe = match ($agrupar) {
            'dia' => now()->subDays(29),
            'semana' => now()->subWeeks(11)->startOfWeek(Carbon::MONDAY),
            'ano' => now()->subYears(4)->startOfYear(),
            default => now()->subMonths(11)->startOfMonth(),
        };

        $de = $this->data($request->input('de')) ?? $padraoDe->startOfDay();
        $ate = $this->data($request->input('ate')) ?? now()->endOfDay();
        if ($ate->lessThan($de)) {
            [$de, $ate] = [$ate, $de];
        }

        // Quem é de uma regional vê só a sua
        $restrita = $request->user()->regionalRestrita();
        $regionalId = $restrita ?? ($request->filled('regional') ? $request->integer('regional') : null);

        $motivo = in_array($request->input('motivo'), \App\Support\Opcoes::rotulos('motivo_desfiliacao'), true) || $request->input('motivo') === 'Não informado'
            ? $request->input('motivo') : null;

        return [$de, $ate, $agrupar, $regionalId, $motivo];
    }

    private function data(?string $valor): ?Carbon
    {
        if (!$valor) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $valor)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
