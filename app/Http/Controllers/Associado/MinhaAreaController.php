<?php

namespace App\Http\Controllers\Associado;

use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Models\AtendimentoPedido;
use App\Models\ConvenioGuia;
use App\Models\ConvenioServico;
use App\Models\DocumentoAssociadoTipo;
use App\Models\Empresa;
use App\Models\ProtocoloTipo;
use App\Services\Convenios\ConvenioService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Minha Página: "O que você precisa?", pedido de atendimento e convênios (guias) */
class MinhaAreaController extends Controller
{
    private function associado(Request $request): Associado
    {
        abort_unless($request->user()->associado_id, 403, 'Seu usuário não está ligado a um cadastro de associado.');

        return Associado::withoutGlobalScopes()->findOrFail($request->user()->associado_id);
    }

    /** Tudo o que o associado pode pedir, num lugar só */
    public function servicos(Request $request)
    {
        $this->associado($request);

        return view('minha-area.servicos', [
            'requerimentos' => ProtocoloTipo::where('ativo', true)->where('associado_pode_abrir', true)->orderBy('nome')->get(),
            'documentos' => \Illuminate\Support\Facades\Schema::hasTable('documentos_associado_tipos') ? DocumentoAssociadoTipo::where('disponivel', true)->orderBy('ordem')->limit(6)->get() : collect(),
            'convenios' => Empresa::where('convenio_ativo', true)->whereHas('servicosConvenio', fn ($q) => $q->where('ativo', true))->count(),
        ]);
    }

    // ---------- Pedido de atendimento ----------

    public function atendimento(Request $request)
    {
        $a = $this->associado($request);

        return view('minha-area.atendimento', ['pedidos' => AtendimentoPedido::with('atendimento.advogado')->where('associado_id', $a->id)->latest()->limit(20)->get(),
            'telefone' => $a->contato?->tel_celular]);
    }

    public function pedirAtendimento(Request $request)
    {
        $a = $this->associado($request);
        $d = $request->validate([
            'area' => ['required', Rule::in(array_keys(AtendimentoPedido::AREAS))],
            'modalidade' => ['required', Rule::in(['presencial', 'online', 'telefone'])],
            'para' => ['nullable', 'string', 'max:120'],
            'preferencia' => ['nullable', 'string', 'max:300'],
            'assunto' => ['required', 'string', 'min:5', 'max:1000'],
            'telefone' => ['nullable', 'string', 'max:30'],
        ], ['assunto.required' => 'Conte em poucas palavras o assunto.', 'assunto.min' => 'Conte em poucas palavras o assunto.']);
        if (AtendimentoPedido::where('associado_id', $a->id)->where('status', 'pendente')->count() >= 3) {
            return back()->with('error', 'Você já tem pedidos aguardando. A ASPRA vai entrar em contato.');
        }
        AtendimentoPedido::create($d + ['associado_id' => $a->id]);

        return back()->with('success', 'Pedido enviado! A secretaria da ASPRA vai marcar o dia e a hora e avisar você aqui.');
    }

    public function cancelarAtendimento(Request $request, AtendimentoPedido $pedido)
    {
        abort_unless((int) $pedido->associado_id === (int) $this->associado($request)->id && $pedido->status === 'pendente', 403);
        $pedido->update(['status' => 'cancelado', 'resposta' => 'Cancelado pelo associado']);

        return back()->with('success', 'Pedido cancelado.');
    }

    // ---------- Convênios ----------

    public function convenios(Request $request, ConvenioService $servico)
    {
        $a = $this->associado($request);
        $empresas = Empresa::where('convenio_ativo', true)->with(['servicosConvenio' => fn ($q) => $q->where('ativo', true)->orderBy('nome')])->orderBy('nome')->get()
            ->filter(fn ($e) => $e->servicosConvenio->isNotEmpty());

        return view('minha-area.convenios', [
            'empresas' => $empresas,
            'direito' => $empresas->flatMap->servicosConvenio->mapWithKeys(fn ($s) => [$s->id => $servico->semDireito($a, $s->setRelation('empresa', $empresas->firstWhere('id', $s->empresa_id)), false)]),
            'guias' => ConvenioGuia::with(['servico', 'empresa'])->where('associado_id', $a->id)->latest()->limit(30)->get(),
            'dependentes' => $a->dependentes,
        ]);
    }

    public function pedirGuia(Request $request, ConvenioService $servico, ConvenioServico $convenioServico)
    {
        $a = $this->associado($request);
        $d = $request->validate(['para' => ['required', Rule::in(['titular', 'dependente'])], 'dependente' => ['nullable', 'required_if:para,dependente', 'string', 'max:150'],
            'parentesco' => ['nullable', 'string', 'max:60']], ['dependente.required_if' => 'Escreva o nome do dependente.']);
        try {
            $g = $servico->pedir($request->user(), $a, $convenioServico, $d['para'] === 'dependente' ? $d['dependente'] : null, $d['parentesco'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('minha-area.guia', $g)->with('success', $g->status === 'autorizada'
            ? 'Guia autorizada! Mostre este código na empresa.' : 'Pedido enviado. A ASPRA vai analisar e você será avisado aqui.');
    }

    public function guia(Request $request, ConvenioGuia $guia)
    {
        abort_unless((int) $guia->associado_id === (int) $this->associado($request)->id, 403);

        return view('minha-area.guia', ['g' => $guia->load(['servico', 'empresa'])]);
    }
}
