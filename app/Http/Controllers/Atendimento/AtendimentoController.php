<?php

namespace App\Http\Controllers\Atendimento;

use App\Exceptions\AtendimentoException;
use App\Http\Controllers\Controller;
use App\Http\Requests\AtendimentoRequest;
use App\Http\Requests\RemarcarAtendimentoRequest;
use App\Models\Advogado;
use App\Models\Associado;
use App\Models\Atendimento;
use App\Services\AtendimentoService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Agenda de atendimentos com advogados (admin e moderador, ver routes/web/admin.php).
 * O financeiro não tem acesso. O resumo só aparece nas telas daqui.
 */
class AtendimentoController extends Controller
{
    public function __construct(private AtendimentoService $servico)
    {
    }

    /** Agenda: atrasados no topo e a lista filtrada (padrão: de hoje em diante) */
    public function index(Request $request)
    {
        $filtros = $request->validate([
            'de' => ['nullable', 'date'],
            'ate' => ['nullable', 'date', 'after_or_equal:de'],
            'advogado_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(array_keys(Atendimento::STATUS))],
            'modalidade' => ['nullable', Rule::in(array_keys(Atendimento::MODALIDADES))],
        ]);

        $de = Carbon::parse($filtros['de'] ?? today())->startOfDay();
        $ate = isset($filtros['ate']) ? Carbon::parse($filtros['ate'])->endOfDay() : null;
        $advogadoId = $filtros['advogado_id'] ?? null;

        $atendimentos = Atendimento::with(['associado:id,nome', 'advogado:id,nome'])
            ->where('data_hora', '>=', $de)
            ->when($ate, fn ($q) => $q->where('data_hora', '<=', $ate))
            ->when($advogadoId, fn ($q) => $q->where('advogado_id', $advogadoId))
            ->when($filtros['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filtros['modalidade'] ?? null, fn ($q, $modalidade) => $q->where('modalidade', $modalidade))
            ->orderBy('data_hora')
            ->paginate(30)
            ->withQueryString();

        // Abertos com horário passado: falta registrar concluído ou faltou
        $atrasados = Atendimento::abertos()
            ->with(['associado:id,nome', 'advogado:id,nome'])
            ->where('data_hora', '<', now())
            ->when($advogadoId, fn ($q) => $q->where('advogado_id', $advogadoId))
            ->orderBy('data_hora')
            ->get();

        $advogados = Advogado::orderByDesc('ativo')->orderBy('nome')->get(['id', 'nome', 'ativo']);

        return view('atendimentos.index', compact('atendimentos', 'atrasados', 'advogados', 'de', 'ate'));
    }

    /** Passo 1: buscar o associado. Passo 2 (com ?associado=ID): formulário da marcação. */
    public function create(Request $request)
    {
        $associado = $request->filled('associado')
            ? Associado::find($request->integer('associado'))
            : null;

        $busca = trim((string) $request->query('busca'));
        $resultados = collect();

        if (!$associado && mb_strlen($busca) >= 3) {
            $digitos = preg_replace('/\D/', '', $busca);

            $resultados = Associado::query()
                ->where(function ($q) use ($busca, $digitos) {
                    $q->where('nome', 'like', "%{$busca}%")
                        ->orWhere('matricula', 'like', "%{$busca}%")
                        // Cadastros antigos podem ter o CPF gravado com máscara
                        ->orWhere('cpf', 'like', "%{$busca}%");
                    if (strlen($digitos) >= 3) {
                        $q->orWhere('cpf', 'like', "%{$digitos}%");
                    }
                })
                ->orderBy('nome')
                ->limit(20)
                ->get(['id', 'nome', 'cpf', 'matricula']);
        }

        $advogados = Advogado::ativos()->orderBy('nome')->get(['id', 'nome', 'oab']);

        return view('atendimentos.create', compact('associado', 'busca', 'resultados', 'advogados'));
    }

    public function store(AtendimentoRequest $request)
    {
        try {
            $atendimento = $this->servico->marcar(
                $request->only(AtendimentoRequest::CAMPOS),
                $request->user(),
                $request->boolean('confirmar_conflito')
            );
        } catch (AtendimentoException $e) {
            return $this->voltarComErro($e);
        }

        // Veio de um pedido feito pelo associado na Minha Página: o pedido fica "marcado" e ele é avisado
        if ($request->filled('pedido_id') && ($pedido = \App\Models\AtendimentoPedido::where('id', $request->integer('pedido_id'))->where('status', 'pendente')->first())
            && (int) $pedido->associado_id === (int) $atendimento->associado_id) {
            $pedido->update(['status' => 'agendado', 'atendimento_id' => $atendimento->id, 'tratado_por' => $request->user()->id]);
            \App\Models\Notificacao::create(['associado_id' => $pedido->associado_id, 'titulo' => 'Atendimento marcado',
                'mensagem' => 'Seu atendimento foi marcado para ' . $atendimento->data_hora->format('d/m/Y \à\s H:i') . '. Veja os detalhes na Minha Página.', 'lida' => false]);
        }

        return redirect()->route('atendimentos.show', $atendimento)->with('success', 'Atendimento marcado.');
    }

    public function show(Atendimento $atendimento)
    {
        $atendimento->load([
            'associado:id,nome,cpf,matricula',
            'advogado',
            'criador:id,name',
            'fechador:id,name',
            'remarcacoes.advogadoAnterior:id,nome',
            'remarcacoes.advogadoNovo:id,nome',
            'remarcacoes.usuario:id,name',
        ]);

        $advogados = Advogado::ativos()->orderBy('nome')->get(['id', 'nome']);

        return view('atendimentos.show', compact('atendimento', 'advogados'));
    }

    /** Modalidade, local, link e assunto (ex.: mandar o link da reunião depois). Data e advogado: remarcar. */
    public function update(Request $request, Atendimento $atendimento)
    {
        if (!$atendimento->aberto()) {
            return back()->with('error', 'Só atendimento aberto pode ser alterado.');
        }

        $online = $request->input('modalidade') === Atendimento::ONLINE;
        $request->merge([
            'local' => $online ? null : (trim((string) $request->input('local')) ?: 'Sede'),
            'link' => $online ? $request->input('link') : null,
        ]);

        $dados = $request->validate([
            'modalidade' => ['required', Rule::in(array_keys(Atendimento::MODALIDADES))],
            'local' => ['nullable', 'string', 'max:255'],
            'link' => ['nullable', 'url', 'max:500'],
            'assunto' => ['required', 'string', 'max:2000'],
        ], [
            'link.url' => 'Informe um link válido, começando com https://',
            'assunto.required' => 'Informe o assunto.',
        ]);

        $atendimento->update($dados);

        return back()->with('success', 'Atendimento atualizado.');
    }

    public function remarcar(RemarcarAtendimentoRequest $request, Atendimento $atendimento)
    {
        try {
            $this->servico->remarcar(
                $atendimento,
                $request->integer('advogado_id'),
                $request->input('data_hora'),
                $request->user(),
                $request->boolean('confirmar_conflito')
            );
        } catch (AtendimentoException $e) {
            return $this->voltarComErro($e);
        }

        return back()->with('success', 'Atendimento remarcado.');
    }

    public function cancelar(Request $request, Atendimento $atendimento)
    {
        $dados = $request->validate(
            ['motivo_cancelamento' => ['required', 'string', 'min:5', 'max:1000']],
            [
                'motivo_cancelamento.required' => 'Informe o motivo do cancelamento.',
                'motivo_cancelamento.min' => 'Descreva o motivo com pelo menos 5 caracteres.',
            ]
        );

        try {
            $this->servico->cancelar($atendimento, trim($dados['motivo_cancelamento']), $request->user());
        } catch (AtendimentoException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Atendimento cancelado.');
    }

    public function concluir(Request $request, Atendimento $atendimento)
    {
        $dados = $request->validate(['resumo' => ['nullable', 'string', 'max:5000']]);

        try {
            $this->servico->concluir($atendimento, $dados['resumo'] ?? null, $request->user());
        } catch (AtendimentoException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Atendimento concluído.');
    }

    public function faltou(Request $request, Atendimento $atendimento)
    {
        try {
            $this->servico->faltou($atendimento, $request->user());
        } catch (AtendimentoException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Falta registrada.');
    }

    /** Em conflito de horário, volta ao formulário com a lista e a opção "marcar mesmo assim" */
    private function voltarComErro(AtendimentoException $e)
    {
        $resposta = back()->withInput()->with('error', $e->getMessage());

        if ($e->ehConflito()) {
            $resposta->with('conflitos', $e->conflitos->map(fn (Atendimento $a) => sprintf(
                '%s — %s',
                $a->data_hora->format('d/m/Y H:i'),
                $a->associado?->nome ?? 'Associado'
            ))->all());
        }

        return $resposta;
    }
}
