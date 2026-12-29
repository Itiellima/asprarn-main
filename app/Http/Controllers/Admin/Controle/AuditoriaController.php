<?php

namespace App\Http\Controllers\Admin\Controle;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Regional;
use App\Models\SessaoAcesso;
use App\Models\User;
use App\Services\AuditoriaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Relatórios de auditoria (o que foi alterado) e de acessos (quem entrou e por quanto tempo).
 * Só admin e presidente. Os registros são apenas consultados: não há edição nem exclusão.
 */
class AuditoriaController extends Controller
{
    public function index(Request $request)
    {
        $registros = $this->filtrar($request)
            ->with(['regional:id,nome'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        return view('controle.auditoria.index', [
            'registros' => $registros,
            'usuarios' => User::orderBy('name')->get(['id', 'name']),
            'regionais' => Regional::orderByDesc('matriz')->orderBy('nome')->get(['id', 'nome']),
            'eventos' => Auditoria::EVENTOS,
            'recursos' => Auditoria::query()->whereNotNull('recurso_tipo')->distinct()->orderBy('recurso_tipo')->pluck('recurso_tipo'),
            'resumo' => $this->resumo(),
        ]);
    }

    public function show(Auditoria $auditoria)
    {
        $auditoria->load(['usuario:id,name,email', 'regional:id,nome']);

        // Histórico do mesmo registro, para ver a sequência de alterações
        $historico = $auditoria->recurso_tipo && $auditoria->recurso_id
            ? Auditoria::where('recurso_tipo', $auditoria->recurso_tipo)
                ->where('recurso_id', $auditoria->recurso_id)
                ->orderByDesc('created_at')->orderByDesc('id')
                ->limit(50)->get()
            : collect();

        return view('controle.auditoria.show', compact('auditoria', 'historico'));
    }

    public function exportar(Request $request, AuditoriaService $servico): StreamedResponse
    {
        $servico->registrar('exportou', ['recurso_tipo' => 'Auditoria', 'recurso_descricao' => 'Exportou o relatório de auditoria']);

        $query = $this->filtrar($request)->orderByDesc('created_at')->orderByDesc('id');
        $nome = 'auditoria_' . now()->format('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($query) {
            $saida = fopen('php://output', 'w');
            fwrite($saida, "\xEF\xBB\xBF"); // BOM: o Excel abre os acentos certos
            fputcsv($saida, ['Data/hora', 'Usuário', 'Regional', 'Ação', 'Registro', 'Id', 'Descrição', 'Antes', 'Depois', 'IP'], ';');

            $query->with('regional:id,nome')->chunk(500, function ($registros) use ($saida) {
                foreach ($registros as $r) {
                    fputcsv($saida, [
                        $r->created_at?->format('d/m/Y H:i:s'),
                        $r->user_nome,
                        $r->regional?->nome,
                        $r->eventoDescricao(),
                        $r->recurso_tipo,
                        $r->recurso_id,
                        $r->recurso_descricao,
                        $r->antes ? json_encode($r->antes, JSON_UNESCAPED_UNICODE) : '',
                        $r->depois ? json_encode($r->depois, JSON_UNESCAPED_UNICODE) : '',
                        $r->ip,
                    ], ';');
                }
            });

            fclose($saida);
        }, $nome, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function acessos(Request $request)
    {
        $de = $this->data($request->input('de')) ?? now()->subDays(30)->startOfDay();
        $ate = $this->data($request->input('ate'))?->endOfDay();

        $sessoes = SessaoAcesso::query()
            ->with(['usuario:id,name,email,regional_id', 'equipamento', 'rede'])
            ->when($request->filled('usuario'), fn ($q) => $q->where('user_id', $request->integer('usuario')))
            ->when($request->input('equipamento') === 'aspra', fn ($q) => $q->whereHas('equipamento', fn ($e) => $e->where('da_aspra', true)))
            ->when($request->input('equipamento') === 'pessoal', fn ($q) => $q->whereHas('equipamento', fn ($e) => $e->where('da_aspra', false)))
            ->when($request->input('equipamento') === 'sem_nome', fn ($q) => $q->whereNull('equipamento_id'))
            ->where('entrou_em', '>=', $de)
            ->when($ate, fn ($q) => $q->where('entrou_em', '<=', $ate))
            ->orderByDesc('entrou_em')
            ->paginate(30)
            ->withQueryString();

        // Tempo total por usuário no período (para o quadro-resumo)
        $porUsuario = SessaoAcesso::query()
            ->with(['usuario:id,name', 'equipamento'])
            ->where('entrou_em', '>=', $de)
            ->when($ate, fn ($q) => $q->where('entrou_em', '<=', $ate))
            ->when($request->filled('usuario'), fn ($q) => $q->where('user_id', $request->integer('usuario')))
            ->get()
            ->groupBy('user_id')
            ->map(fn ($lista) => [
                'usuario' => $lista->first()->usuario?->name ?? '—',
                'acessos' => $lista->count(),
                'na_aspra' => $lista->filter(fn ($s) => $s->equipamento?->da_aspra === true)->count(),
                'pessoal' => $lista->filter(fn ($s) => $s->equipamento?->da_aspra === false)->count(),
                'minutos' => $lista->sum(fn (SessaoAcesso $s) => $s->duracaoMinutos()),
                'ultimo' => $lista->max('entrou_em'),
            ])
            ->sortByDesc('minutos')
            ->values();

        return view('controle.auditoria.acessos', [
            'sessoes' => $sessoes,
            'porUsuario' => $porUsuario,
            'usuarios' => User::orderBy('name')->get(['id', 'name']),
            'de' => $de,
            'ate' => $ate,
            'conectados' => SessaoAcesso::whereNull('saiu_em')
                ->where('ultima_atividade_em', '>', now()->subMinutes((int) config('session.lifetime', 120)))
                ->distinct('user_id')->count('user_id'),
        ]);
    }

    private function filtrar(Request $request): Builder
    {
        return Auditoria::query()
            ->when($request->filled('usuario'), fn ($q) => $q->where('user_id', $request->integer('usuario')))
            ->when($request->filled('evento'), fn ($q) => $q->where('evento', $request->input('evento')))
            ->when($request->filled('recurso'), fn ($q) => $q->where('recurso_tipo', $request->input('recurso')))
            ->when($request->filled('regional'), fn ($q) => $q->where('regional_id', $request->integer('regional')))
            ->when($request->filled('busca'), function ($q) use ($request) {
                $busca = '%' . $request->input('busca') . '%';
                $q->where(fn ($q) => $q->where('recurso_descricao', 'like', $busca)->orWhere('user_nome', 'like', $busca));
            })
            ->when($this->data($request->input('de')), fn ($q, $de) => $q->where('created_at', '>=', $de->startOfDay()))
            ->when($this->data($request->input('ate')), fn ($q, $ate) => $q->where('created_at', '<=', $ate->endOfDay()));
    }

    private function resumo(): array
    {
        $hoje = now()->startOfDay();

        return [
            'hoje' => Auditoria::where('created_at', '>=', $hoje)->count(),
            'alteracoes_hoje' => Auditoria::where('created_at', '>=', $hoje)->whereIn('evento', ['criado', 'alterado', 'excluido'])->count(),
            'exclusoes_30d' => Auditoria::where('created_at', '>=', now()->subDays(30))->where('evento', 'excluido')->count(),
            'falhas_login_7d' => Auditoria::where('created_at', '>=', now()->subDays(7))->where('evento', 'login_falhou')->count(),
        ];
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
