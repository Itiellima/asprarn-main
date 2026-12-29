<?php

namespace App\Http\Controllers\Plantao;

use App\Http\Controllers\Controller;
use App\Models\Juridico\TipoCaso;
use App\Models\Plantao\Caso;
use App\Models\Plantao\Escala;
use App\Models\ProtocoloUnidade;
use App\Models\User;
use App\Models\Whatsapp\Conversa;
use App\Services\Plantao\PlantaoService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class PlantaoController extends Controller
{
    public function __construct(private PlantaoService $plantao)
    {
    }

    public function index(Request $r)
    {
        $u = $r->user();
        abort_unless($this->plantao->ehEquipe($u), 403);
        $gerencia = $this->plantao->gerencia($u);
        $casos = Caso::with(['atendente:id,name', 'advogado:id,name', 'setor:id,sigla', 'distribuidor:id,name'])
            ->when(!$gerencia, fn ($q) => $q->where('atendido_por', $u->id))
            ->when($r->input('ver', 'aguardando') !== 'todos', fn ($q) => $q->where('status', 'aguardando'))
            ->orderByDesc('urgente')->orderByDesc('atendido_em')->paginate(30)->withQueryString();
        $filaPlantao = \Illuminate\Support\Facades\Schema::hasTable('wpp_filas') ? \App\Models\Whatsapp\Fila::where('nome', 'like', '%lant%')->pluck('id') : collect();
        $conversas = $filaPlantao->isEmpty() ? collect() : Conversa::whereIn('fila_id', $filaPlantao)->where('created_at', '>=', now()->subDays(7))
            ->whereNotIn('id', Caso::whereNotNull('conversa_id')->pluck('conversa_id'))->latest('id')->take(20)->get();

        return view('plantao.index', [
            'u' => $u, 'gerencia' => $gerencia, 'casos' => $casos, 'conversas' => $conversas,
            'deServico' => $this->plantao->deServico($u), 'plantonistas' => $this->plantao->plantonistasAgora(),
            'foraDoExpediente' => $this->plantao->foraDoExpediente(),
            'escala' => Escala::with('usuario:id,name')->where(fn ($q) => $q->whereNull('fim')->orWhere('fim', '>=', now()->subDay()))->orderBy('inicio')->take(40)->get(),
            'equipe' => User::role(PlantaoService::PERFIS_EQUIPE)->orderBy('name')->get(['id', 'name']),
            'aguardando' => Caso::where('status', 'aguardando')->count(),
            'feriados' => \App\Services\Plantao\Feriados::doAno((int) $r->input('ano', now()->year)), 'anoFeriados' => (int) $r->input('ano', now()->year),
            'ajustes' => \Illuminate\Support\Facades\Schema::hasTable('plantao_feriados') ? \Illuminate\Support\Facades\DB::table('plantao_feriados')->whereYear('data', (int) $r->input('ano', now()->year))->pluck('sem_expediente', 'data')->mapWithKeys(fn ($v, $k) => [substr($k, 0, 10) => (bool) $v]) : collect(),
            'hojeFeriado' => \App\Services\Plantao\Feriados::nome(now()),
        ]);
    }

    private function exec(callable $f, string $ok)
    {
        try {
            $f();
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', $ok);
    }

    public function entrar(Request $r)
    {
        return $this->exec(fn () => $this->plantao->entrar($r->user()), 'Você está de plantão. As chamadas do Plantão aparecem para você em qualquer tela do sistema.');
    }

    public function sair(Request $r)
    {
        return $this->exec(fn () => $this->plantao->sair($r->user()), 'Você saiu do plantão.');
    }

    public function escalar(Request $r)
    {
        $d = $r->validate(['user_id' => 'required|exists:users,id', 'inicio' => 'required|date', 'fim' => 'required|date', 'observacao' => 'nullable|string|max:255']);

        return $this->exec(fn () => $this->plantao->escalar($r->user(), User::findOrFail($d['user_id']), Carbon::parse($d['inicio']), Carbon::parse($d['fim']), $d['observacao'] ?? null),
            'Plantão incluído na escala.');
    }

    public function tirarDaEscala(Request $r, Escala $escala)
    {
        abort_unless($this->plantao->gerencia($r->user()), 403);
        $escala->inicio->isFuture() ? $escala->delete() : $escala->update(['fim' => now()]);
        $this->plantao->registrar('plantao_escala_retirada', "Retirado da escala: {$escala->usuario?->name} ({$escala->inicio->format('d/m/Y H:i')})", $r->user(), $escala->id);

        return back()->with('success', 'Escala atualizada.');
    }

    public function registrar(Request $r)
    {
        $u = $r->user();
        abort_unless($this->plantao->deServico($u) || $this->plantao->gerencia($u), 403, 'Só quem está de plantão registra atendimentos do plantão.');
        $d = $r->validate([
            'canal' => 'required|in:telefone,presencial,whatsapp,video', 'nome' => 'required|string|max:150', 'cpf' => 'nullable|string|max:14',
            'telefone' => 'nullable|string|max:30', 'assunto' => 'required|string|max:200', 'relato' => 'nullable|string|max:5000',
            'providencias' => 'nullable|string|max:3000', 'urgente' => 'nullable|boolean', 'atendido_em' => 'nullable|date',
        ]);
        $c = $this->plantao->novoCaso($u, $d);

        return back()->with('success', "Atendimento registrado como {$c->numero}. Fica aguardando a distribuição.");
    }

    public function daConversa(Request $r, Conversa $conversa)
    {
        $u = $r->user();
        abort_unless($this->plantao->deServico($u) || $this->plantao->gerencia($u), 403);
        $c = $this->plantao->casoDaConversa($u, $conversa);

        return redirect()->route('plantao.caso', $c)->with('success', "Conversa registrada como {$c->numero}.");
    }

    public function caso(Request $r, Caso $caso)
    {
        $u = $r->user();
        abort_unless($this->plantao->gerencia($u) || $caso->atendido_por === $u->id, 403);

        return view('plantao.caso', [
            'caso' => $caso->load(['atendente:id,name', 'advogado:id,name', 'setor', 'distribuidor:id,name']), 'gerencia' => $this->plantao->gerencia($u),
            'advogados' => User::role('advogado')->orderBy('name')->get(['id', 'name']),
            'setores' => ProtocoloUnidade::where('ativa', true)->where('sigla', '!=', 'PLANTAO')->orderBy('sigla')->get(['id', 'sigla', 'nome']),
            'tiposCaso' => TipoCaso::where('ativo', true)->orderBy('nome')->get(['id', 'nome', 'categoria']),
        ]);
    }

    public function distribuir(Request $r, Caso $caso)
    {
        $d = $r->validate(['destino_tipo' => 'required|in:advogado,setor', 'advogado_id' => 'required_if:destino_tipo,advogado|nullable|integer',
            'setor_id' => 'required_if:destino_tipo,setor|nullable|integer', 'tipo_caso_id' => 'nullable|integer', 'despacho' => 'nullable|string|max:2000'],
            ['advogado_id.required_if' => 'Escolha o advogado.', 'setor_id.required_if' => 'Escolha o setor.']);
        $destino = (int) ($d['destino_tipo'] === 'advogado' ? $d['advogado_id'] : $d['setor_id']);

        return $this->exec(fn () => $this->plantao->distribuir($r->user(), $caso, $d['destino_tipo'], $destino, $d['despacho'] ?? null, $d['tipo_caso_id'] ?? null),
            "Caso {$caso->numero} distribuído.");
    }

    public function feriado(Request $r)
    {
        $d = $r->validate(['data' => 'required|date', 'nome' => 'required|string|max:120', 'sem_expediente' => 'required|in:0,1']);

        return $this->exec(fn () => $this->plantao->ajustarFeriado($r->user(), Carbon::parse($d['data']), $d['nome'], (bool) $d['sem_expediente']), 'Feriados atualizados.');
    }

    public function desfazerFeriado(Request $r, string $data)
    {
        return $this->exec(fn () => $this->plantao->desfazerAjusteFeriado($r->user(), $data), 'Ajuste desfeito.');
    }

    public function arquivar(Request $r, Caso $caso)
    {
        $d = $r->validate(['motivo' => 'required|string|max:500']);

        return $this->exec(fn () => $this->plantao->arquivar($r->user(), $caso, $d['motivo']), "Caso {$caso->numero} arquivado.");
    }
}
