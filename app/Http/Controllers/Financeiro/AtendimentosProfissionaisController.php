<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Models\ConvenioGuia;
use App\Models\Empresa;
use App\Models\Reuniao\Reuniao;
use App\Models\User;
use App\Services\AuditoriaService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Atendimentos dos profissionais conveniados ou contratados no mês, para fins de pagamento (27/12/2026).
 * Só números: atendimentos por vídeo realizados (o atendido entrou), tempo, faltas e atendimentos presenciais (guias confirmadas).
 * Nenhum nome de associado ou dependente aparece aqui: o conteúdo dos atendimentos é privado.
 */
class AtendimentosProfissionaisController extends Controller
{
    private function mes(Request $r): string
    {
        // Os contratados recebem até o dia 15 do mês seguinte: por padrão, abre o mês anterior (o que está para pagar)
        return preg_match('/^\d{4}-\d{2}$/', (string) $r->query('mes')) ? $r->query('mes') : now()->subMonthNoOverflow()->format('Y-m');
    }

    public function linhas(string $mes): Collection
    {
        $ini = Carbon::parse($mes . '-01')->startOfMonth();
        $fim = $ini->copy()->endOfMonth();
        $linhas = collect();
        $chave = fn ($empresaId, $userId) => ($empresaId ?: 0) . '-' . ($userId ?: 0);
        $nova = fn ($empresaId, $userId) => ['empresa' => Empresa::find($empresaId)?->nome ?? '—', 'profissional' => $userId ? (User::find($userId)?->name ?? '—') : '—',
            'video' => 0, 'minutos' => 0, 'faltas' => 0, 'presencial' => 0];

        // Por vídeo: atendimento encerrado no mês; realizado quando o atendido (associado ou dependente) entrou na sala
        $reunioes = Reuniao::with('participantes')->where('tipo', 'saude')->whereIn('status', ['encerrada', 'cancelada'])
            ->whereBetween('encerrada_em', [$ini, $fim])->get();
        foreach ($reunioes as $r) {
            $k = $chave($r->empresa_id, $r->criada_por);
            $l = $linhas->get($k, $nova($r->empresa_id, $r->criada_por));
            $atendidos = $r->participantes->where('papel', '!=', 'organizador')->where('status', 'admitido')->whereNotNull('entrou_em');
            if ($r->status === 'encerrada' && $atendidos->isNotEmpty()) {
                $l['video']++;
                $l['minutos'] += intdiv((int) $atendidos->max('segundos'), 60);
            } else {
                $l['faltas']++;
            }
            $linhas->put($k, $l);
        }

        // Presencial: guias de convênio confirmadas pela empresa no mês
        $guias = ConvenioGuia::where('status', 'realizada')->whereBetween('realizada_em', [$ini, $fim])
            ->selectRaw('empresa_id, realizada_por, count(*) as total')->groupBy('empresa_id', 'realizada_por')->get();
        foreach ($guias as $g) {
            $k = $chave($g->empresa_id, $g->realizada_por);
            $l = $linhas->get($k, $nova($g->empresa_id, $g->realizada_por));
            $l['presencial'] += (int) $g->total;
            $linhas->put($k, $l);
        }

        return $linhas->map(fn ($l) => $l + ['total' => $l['video'] + $l['presencial']])->sortBy(['empresa', 'profissional'])->values();
    }

    /** Pagamento dos contratados: até o dia 15 do mês seguinte ao dos atendimentos */
    public static function prazoPagamento(string $mes): Carbon
    {
        return Carbon::parse($mes . '-01')->addMonthNoOverflow()->day(15);
    }

    public function index(Request $r)
    {
        $mes = $this->mes($r);

        return view('financeiro.atendimentos.index', ['mes' => $mes, 'linhas' => $this->linhas($mes), 'prazo' => self::prazoPagamento($mes)]);
    }

    public function exportar(Request $r, AuditoriaService $auditoria)
    {
        $mes = $this->mes($r);
        $csv = ["\xEF\xBB\xBFMês;Empresa / profissional conveniado;Usuário que atendeu;Atendimentos por vídeo realizados;Tempo por vídeo (min);Marcados por vídeo sem comparecimento;Atendimentos presenciais (guias confirmadas);Total de atendimentos;Pagamento até"];
        foreach ($this->linhas($mes) as $l) {
            $csv[] = implode(';', array_map(fn ($v) => '"' . str_replace('"', '""', (string) $v) . '"',
                [Carbon::parse($mes . '-01')->format('m/Y'), $l['empresa'], $l['profissional'], $l['video'], $l['minutos'], $l['faltas'], $l['presencial'], $l['total'], self::prazoPagamento($mes)->format('d/m/Y')]));
        }
        $auditoria->registrar('exportou', ['recurso_tipo' => 'Financeiro', 'recurso_descricao' => "Atendimentos dos profissionais para pagamento – {$mes}"]);

        return response(implode("\r\n", $csv), 200, ['Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="atendimentos-profissionais-' . $mes . '.csv"']);
    }
}
