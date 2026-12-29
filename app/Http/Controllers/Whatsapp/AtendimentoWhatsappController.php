<?php

namespace App\Http\Controllers\Whatsapp;

use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Models\User;
use App\Models\Whatsapp\Conversa;
use App\Models\Whatsapp\Fila;
use App\Models\Whatsapp\Mensagem;
use App\Services\Whatsapp\ArquivoAtendimento;
use App\Services\Whatsapp\AtendimentoService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Caixa de atendimento pelo WhatsApp (equipe) */
class AtendimentoWhatsappController extends Controller
{
    public function __construct(private AtendimentoService $servico)
    {
    }

    public function index(Request $request)
    {
        $u = $request->user();
        $minhasFilas = $this->servico->filasDo($u);
        $aba = $request->input('aba', 'fila');

        $base = Conversa::with('canal', 'fila', 'atendente:id,name', 'associado:id,nome')
            ->when($request->filled('setor'), fn ($q) => $q->where('fila_id', $request->setor));

        $q = match ($aba) {
            'meus' => (clone $base)->where('atendente_id', $u->id)->where('status', 'atendimento'),
            'andamento' => (clone $base)->where('status', 'atendimento')->whereIn('fila_id', $minhasFilas),
            'robo' => (clone $base)->where('status', 'robo'),
            'encerrados' => (clone $base)->where('status', 'encerrada')->where(fn ($q) => $q->whereIn('fila_id', $minhasFilas)->orWhere('atendente_id', $u->id)),
            default => (clone $base)->where('status', 'fila')->whereIn('fila_id', $minhasFilas),
        };
        if ($aba === 'robo' && !$this->servico->ehGestor($u)) {
            $q->whereRaw('1 = 0');
        }

        return view('whatsapp.index', [
            'conversas' => $q->orderByDesc('ultima_mensagem_em')->paginate(30)->withQueryString(),
            'aba' => $aba,
            'contagem' => [
                'fila' => Conversa::where('status', 'fila')->whereIn('fila_id', $minhasFilas)->count(),
                'meus' => Conversa::where('status', 'atendimento')->where('atendente_id', $u->id)->count(),
                'andamento' => Conversa::where('status', 'atendimento')->whereIn('fila_id', $minhasFilas)->count(),
            ],
            'filas' => Fila::whereIn('id', $minhasFilas)->orderBy('nome')->get(),
            'gestor' => $this->servico->ehGestor($u),
        ]);
    }

    public function show(Request $request, Conversa $conversa)
    {
        abort_unless($this->servico->podeVer($request->user(), $conversa), 403, 'Você não atende neste setor.');
        $this->servico->marcarLida($conversa);
        $conversa->load('canal', 'fila', 'atendente', 'associado.contato', 'mensagens');

        return view('whatsapp.show', [
            'c' => $conversa,
            'filas' => Fila::where('ativa', true)->orderBy('nome')->get(),
            'colegas' => User::whereHas('roles', fn ($q) => $q->whereIn('name', AtendimentoService::GESTORES))
                ->orWhereIn('id', \Illuminate\Support\Facades\DB::table('wpp_fila_user')->where('fila_id', $conversa->fila_id)->pluck('user_id'))
                ->orderBy('name')->get(['id', 'name']),
            'anteriores' => Conversa::where('telefone', $conversa->telefone)->whereKeyNot($conversa->id)->latest('id')->limit(5)->get(),
        ]);
    }

    /** Atualização automática da conversa (a tela pede a cada poucos segundos) */
    public function mensagens(Request $request, Conversa $conversa)
    {
        abort_unless($this->servico->podeVer($request->user(), $conversa), 403);
        $this->servico->marcarLida($conversa);

        $html = view('whatsapp._mensagens', ['c' => $conversa->load('mensagens')])->render();

        return response()->json([
            'html' => $html,
            'versao' => md5($html), // muda também quando a mensagem passa de "enviando" para "entregue"
            'ultima' => $conversa->mensagens->last()?->id,
            'status' => $conversa->status,
        ]);
    }

    public function assumir(Request $request, Conversa $conversa)
    {
        return $this->executar(fn () => $this->servico->assumir($request->user(), $conversa), 'Atendimento assumido.');
    }

    public function responder(Request $request, Conversa $conversa)
    {
        $mb = ArquivoAtendimento::MAX_KB / 1024;
        $d = $request->validate([
            'texto' => ['required_without:arquivo', 'nullable', 'string', 'max:4000'],
            'arquivo' => ['nullable', 'file', 'max:' . ArquivoAtendimento::MAX_KB],
        ], ['texto.required_without' => 'Escreva a mensagem ou escolha um arquivo.', 'arquivo.max' => "O arquivo passa de {$mb} MB.", 'arquivo.uploaded' => "O arquivo não chegou inteiro ou passa de {$mb} MB."]);

        return $this->executar(fn () => $this->servico->responder($request->user(), $conversa, $d['texto'] ?? null, $request->file('arquivo'), $request->boolean('gravado')), null);
    }

    /** Foto, documento ou áudio da conversa: só para quem pode ver a conversa */
    public function arquivo(Request $request, Conversa $conversa, Mensagem $mensagem)
    {
        abort_unless($this->servico->podeVer($request->user(), $conversa), 403);
        abort_unless((int) $mensagem->conversa_id === (int) $conversa->id, 404);
        $disco = Storage::disk(ArquivoAtendimento::DISCO);
        abort_unless($mensagem->arquivo_caminho && $disco->exists($mensagem->arquivo_caminho), 404);

        // Cópia temporária: o tocador de áudio (Safari) pede o arquivo em pedaços, e assim a resposta atende
        $tmp = tempnam(sys_get_temp_dir(), 'wpp');
        file_put_contents($tmp, $disco->get($mensagem->arquivo_caminho));
        $naTela = $mensagem->arquivo_tipo !== 'documento' || $mensagem->arquivo_mime === 'application/pdf';
        $baixar = $request->boolean('baixar') || !$naTela;

        return response()->file($tmp, ['Content-Type' => $mensagem->arquivo_mime, 'X-Content-Type-Options' => 'nosniff'])
            ->setContentDisposition($baixar ? 'attachment' : 'inline', $mensagem->arquivo_nome, str_replace('%', '', Str::ascii($mensagem->arquivo_nome)))
            ->setPrivate()->setMaxAge(600)->deleteFileAfterSend();
    }

    public function guardarArquivo(Request $request, Conversa $conversa, Mensagem $mensagem)
    {
        abort_unless((int) $mensagem->conversa_id === (int) $conversa->id, 404);

        return $this->executar(fn () => $this->servico->guardarArquivo($request->user(), $conversa, $mensagem), 'Arquivo atualizado.');
    }

    public function nota(Request $request, Conversa $conversa)
    {
        $d = $request->validate(['texto' => ['required', 'string', 'max:4000']]);

        return $this->executar(fn () => $this->servico->nota($request->user(), $conversa, $d['texto']), 'Nota interna registrada (o associado não vê).');
    }

    public function transferir(Request $request, Conversa $conversa)
    {
        $d = $request->validate(['destino' => ['required', 'string'], 'motivo' => ['nullable', 'string', 'max:255']], ['destino.required' => 'Escolha para onde transferir.']);
        [$tipo, $id] = array_pad(explode(':', $d['destino'], 2), 2, null);

        return $this->executar(function () use ($request, $conversa, $tipo, $id, $d) {
            if ($tipo === 'setor') {
                $this->servico->transferirParaSetor($request->user(), $conversa, Fila::findOrFail($id), $d['motivo'] ?? null);
            } else {
                $this->servico->transferirParaAtendente($request->user(), $conversa, User::findOrFail($id), $d['motivo'] ?? null);
            }
        }, 'Atendimento transferido.', route('atendimento.index'));
    }

    public function encerrar(Request $request, Conversa $conversa)
    {
        return $this->executar(fn () => $this->servico->encerrar($request->user(), $conversa), 'Atendimento encerrado.', route('atendimento.index'));
    }

    public function vincular(Request $request, Conversa $conversa)
    {
        $d = $request->validate(['cpf' => ['required', 'string']]);
        $a = Associado::withoutGlobalScope('regional')->get(['id', 'nome', 'cpf'])
            ->first(fn ($x) => preg_replace('/\D/', '', (string) $x->cpf) === str_pad(preg_replace('/\D/', '', $d['cpf']), 11, '0', STR_PAD_LEFT));
        if (!$a) {
            return back()->with('error', 'CPF não encontrado entre os associados.');
        }

        return $this->executar(fn () => $this->servico->vincularAssociado($request->user(), $conversa, Associado::withoutGlobalScope('regional')->find($a->id)), "Contato identificado: {$a->nome}.");
    }

    private function executar(callable $acao, ?string $ok, ?string $destino = null)
    {
        try {
            $acao();
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        $r = $destino ? redirect($destino) : back();

        return $ok ? $r->with('success', $ok) : $r;
    }
}
