<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Models\Financeiro\DecisaoInstancia;
use App\Models\Financeiro\Publicacao;
use App\Services\Financeiro\TransparenciaService;
use App\Models\Financeiro\TransparenciaConfig;
use App\Services\AuditoriaService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Transparência – bastidores:
 *  - Presidências: períodos que o associado pode escolher e decisões das instâncias acima do Conselho Fiscal
 *    (Conselho Deliberativo e Assembleia Geral), com a ata;
 *  - Divulgação: o Tesoureiro (financeiro) pede a divulgação de um período aprovado e o Presidente dá o aval.
 * Tudo na auditoria.
 */
class TransparenciaConfigController extends Controller
{
    private const PRESIDENCIAS = ['presidente', 'presidente_deliberativo'];

    public function index(Request $request, TransparenciaService $servico)
    {
        $user = $request->user();
        $config = TransparenciaConfig::atual();
        $periodicidade = array_key_exists($request->input('periodicidade'), $config->ligadas()) && $request->input('periodicidade') !== 'mandato'
            ? $request->input('periodicidade') : (array_key_first(array_diff_key($config->ligadas(), ['mandato' => 1])) ?? 'anual');

        return view('transparencia.configurar', [
            'config' => $config,
            'presidencia' => $user->hasAnyRole(self::PRESIDENCIAS),
            'tesouraria' => $user->hasRole('financeiro'),
            'periodicidade' => $periodicidade,
            'paraDivulgar' => $user->hasRole('financeiro') ? $servico->paraDivulgar($periodicidade) : collect(),
            'publicacoes' => Publicacao::with('solicitante:id,name', 'avalista:id,name')->orderByRaw("CASE WHEN status = 'aguardando_aval' THEN 0 ELSE 1 END")->orderByDesc('inicio')->get(),
            'decisoes' => DecisaoInstancia::with('autor:id,name')->orderByDesc('data_decisao')->orderByDesc('id')->get(),
        ]);
    }

    /** Tesoureiro: pede a divulgação de um período aprovado */
    public function pedirDivulgacao(Request $request, TransparenciaService $servico, AuditoriaService $auditoria)
    {
        abort_unless($request->user()->hasRole('financeiro'), 403, 'Quem pede a divulgação é o Tesoureiro.');
        $d = $request->validate(['periodicidade' => ['required', Rule::in(array_keys(TransparenciaService::MESES_POR_PERIODO))], 'periodo' => ['required', 'string']]);
        $periodo = $servico->paraDivulgar($d['periodicidade'])->firstWhere('chave', $d['periodo']);
        if (!$periodo) {
            return back()->with('error', 'Este período não está aprovado ou já foi pedido/divulgado.');
        }
        $pub = Publicacao::create([
            'periodicidade' => $d['periodicidade'], 'nome' => $periodo['nome'], 'inicio' => $periodo['inicio'], 'fim' => $periodo['fim'],
            'status' => Publicacao::AGUARDANDO, 'pedido_por' => $request->user()->id, 'pedido_em' => now(),
        ]);
        $auditoria->registrar('transparencia_divulgacao_pedida', ['recurso_tipo' => 'Publicacao', 'recurso_id' => $pub->id,
            'recurso_descricao' => "Pedido de divulgação aos associados: {$pub->nome}"], $request->user());

        return back()->with('success', "Pedido de divulgação de {$pub->nome} enviado ao Presidente.");
    }

    /** Presidente: dá o aval (divulga), recusa ou suspende uma divulgação, com motivo nos dois últimos */
    public function decidirDivulgacao(Request $request, Publicacao $publicacao, AuditoriaService $auditoria)
    {
        $user = $request->user();
        abort_unless($user->hasAnyRole(self::PRESIDENCIAS), 403, 'Quem dá o aval é o Presidente.');
        $d = $request->validate(['acao' => ['required', Rule::in(['aval', 'recusar', 'suspender'])], 'motivo' => ['nullable', 'required_unless:acao,aval', 'string', 'min:10', 'max:1000']],
            ['motivo.*' => 'Escreva o motivo (pelo menos 10 letras; fica na auditoria).']);

        if ($d['acao'] === 'suspender') {
            abort_unless($publicacao->status === Publicacao::PUBLICADA, 422);
            $publicacao->update(['status' => Publicacao::SUSPENSA, 'motivo' => $d['motivo']]);
        } else {
            if ($publicacao->status !== Publicacao::AGUARDANDO) {
                return back()->with('error', 'Este pedido não está mais aguardando o aval.');
            }
            if ($publicacao->pedido_por === $user->id) {
                return back()->with('error', 'Quem pediu a divulgação não pode dar o próprio aval.');
            }
            $publicacao->update(['status' => $d['acao'] === 'aval' ? Publicacao::PUBLICADA : Publicacao::RECUSADA,
                'aval_por' => $user->id, 'aval_em' => now(), 'motivo' => $d['motivo'] ?? null]);
        }

        $auditoria->registrar('transparencia_divulgacao_' . $d['acao'], ['recurso_tipo' => 'Publicacao', 'recurso_id' => $publicacao->id,
            'recurso_descricao' => "{$publicacao->nome}: {$publicacao->statusDescricao()}" . (!empty($d['motivo']) ? ". Motivo: {$d['motivo']}" : '')], $user);

        return back()->with('success', "{$publicacao->nome}: {$publicacao->statusDescricao()}.");
    }

    public function periodicidades(Request $request, AuditoriaService $auditoria)
    {
        abort_unless($request->user()->hasAnyRole(self::PRESIDENCIAS), 403);
        $d = $request->validate(['periodicidades' => ['nullable', 'array'], 'periodicidades.*' => [Rule::in(array_keys(TransparenciaConfig::PERIODICIDADES))]]);
        $config = TransparenciaConfig::atual();
        $antes = array_keys($config->ligadas());
        $config->update(['periodicidades' => array_values(array_unique([...($d['periodicidades'] ?? []), 'anual'])), 'alterado_por' => $request->user()->id]);

        $auditoria->registrar('transparencia_periodos', [
            'recurso_tipo' => 'Transparência', 'recurso_descricao' => 'Períodos da Transparência dos associados',
            'antes' => ['periodos' => implode(', ', $antes)], 'depois' => ['periodos' => implode(', ', array_keys($config->fresh()->ligadas()))],
        ], $request->user());

        return back()->with('success', 'Períodos da Transparência atualizados. O anual (Estatuto) fica sempre disponível.');
    }

    public function registrar(Request $request, AuditoriaService $auditoria)
    {
        abort_unless($request->user()->hasAnyRole(self::PRESIDENCIAS), 403);
        $d = $request->validate([
            'instancia' => ['required', Rule::in(array_keys(DecisaoInstancia::INSTANCIAS))],
            'tipo' => ['required', Rule::in(array_keys(DecisaoInstancia::TIPOS))],
            'descricao' => ['nullable', 'string', 'max:150'],
            'inicio' => ['required', 'date_format:Y-m'],
            'fim' => ['required', 'date_format:Y-m'],
            'data_decisao' => ['required', 'date', 'before_or_equal:today'],
            'resultado' => ['required', Rule::in(array_keys(DecisaoInstancia::RESULTADOS))],
            'observacao' => ['nullable', 'string', 'max:2000'],
            'ata' => ['nullable', 'file', 'mimes:pdf', 'max:20480'],
        ], ['inicio.date_format' => 'Informe o mês inicial.', 'fim.date_format' => 'Informe o mês final.']);

        $inicio = Carbon::createFromFormat('Y-m-d', $d['inicio'] . '-01')->startOfDay();
        $fim = Carbon::createFromFormat('Y-m-d', $d['fim'] . '-01')->startOfDay();
        if ($fim->lt($inicio)) {
            return back()->withInput()->with('error', 'O mês final não pode ser antes do mês inicial.');
        }
        if ($d['tipo'] === 'anual' && ($inicio->month !== 1 || $fim->month !== 12 || $inicio->year !== $fim->year)) {
            return back()->withInput()->with('error', 'Contas do ano: de janeiro a dezembro do mesmo ano.');
        }
        if ($d['tipo'] === 'mandato' && blank($d['descricao'])) {
            return back()->withInput()->with('error', 'Dê um nome ao mandato (ex.: Mandato 2023–2026).');
        }

        $descricao = $d['descricao'] ?: match ($d['tipo']) {
            'anual' => 'Contas de ' . $inicio->year,
            default => 'Contas de ' . ($inicio->isSameMonth($fim) ? $inicio->format('m/Y') : $inicio->format('m/Y') . ' a ' . $fim->format('m/Y')),
        };
        $ata = $request->file('ata')?->store('transparencia/atas', 'documentos');

        $decisao = DecisaoInstancia::create([
            'instancia' => $d['instancia'], 'tipo' => $d['tipo'], 'descricao' => $descricao, 'inicio' => $inicio, 'fim' => $fim,
            'data_decisao' => $d['data_decisao'], 'resultado' => $d['resultado'], 'observacao' => $d['observacao'] ?? null,
            'ata_caminho' => $ata, 'registrado_por' => $request->user()->id,
        ]);

        $auditoria->registrar('contas_decisao_instancia', [
            'recurso_tipo' => 'DecisaoInstancia', 'recurso_id' => $decisao->id,
            'recurso_descricao' => "{$decisao->descricao} ({$decisao->periodoDescricao()}): {$decisao->selo()}" . ($ata ? ' – com ata' : ''),
        ], $request->user());

        return back()->with('success', "Registrado: {$decisao->descricao} – {$decisao->selo()}.");
    }

    public function apagar(Request $request, DecisaoInstancia $decisao, AuditoriaService $auditoria)
    {
        abort_unless($request->user()->hasAnyRole(self::PRESIDENCIAS), 403);
        $d = $request->validate(['motivo' => ['required', 'string', 'min:10', 'max:500']], ['motivo.*' => 'Escreva o motivo (fica na auditoria).']);
        $auditoria->registrar('contas_decisao_apagada', [
            'recurso_tipo' => 'DecisaoInstancia', 'recurso_id' => $decisao->id,
            'recurso_descricao' => "Registro apagado: {$decisao->descricao} ({$decisao->periodoDescricao()}) – {$decisao->selo()}. Motivo: {$d['motivo']}",
        ], $request->user());
        if ($decisao->ata_caminho) {
            Storage::disk('documentos')->delete($decisao->ata_caminho);
        }
        $decisao->delete();

        return back()->with('success', 'Registro apagado.');
    }
}
