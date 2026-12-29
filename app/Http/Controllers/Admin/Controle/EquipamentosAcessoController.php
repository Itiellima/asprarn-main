<?php

namespace App\Http\Controllers\Admin\Controle;

use App\Http\Controllers\Controller;
use App\Models\EquipamentoAcesso;
use App\Models\SessaoAcesso;
use App\Services\AuditoriaService;
use App\Services\EquipamentoAcessoService;
use Illuminate\Http\Request;

/** Nomes dos aparelhos e dos IPs que entram no sistema (só Presidências e Administrador) */
class EquipamentosAcessoController extends Controller
{
    public function __construct(private EquipamentoAcessoService $servico, private AuditoriaService $auditoria)
    {
    }

    public function index()
    {
        $lista = EquipamentoAcesso::with('cadastradoPor:id,name')->orderByDesc('ativo')->orderBy('tipo')->orderBy('nome')->get();
        foreach ($lista as $e) {
            $col = $e->tipo === 'ip' ? 'rede_id' : 'equipamento_id';
            $e->setAttribute('ultimo', SessaoAcesso::where($col, $e->id)->max('entrou_em'));
            $e->setAttribute('quem', SessaoAcesso::where($col, $e->id)->join('users', 'users.id', '=', 'sessoes_acesso.user_id')->distinct()->pluck('users.name')->take(6)->join(', '));
        }

        return view('controle.auditoria.equipamentos', ['lista' => $lista]);
    }

    private function dados(Request $r): array
    {
        return $r->validate(['nome' => 'required|string|max:120', 'da_aspra' => 'required|in:0,1']) + ['da_aspra' => 0];
    }

    public function nomearAparelho(Request $r, SessaoAcesso $sessao)
    {
        $d = $this->dados($r);
        $e = $this->servico->nomearAparelho($sessao, trim($d['nome']), (bool) $d['da_aspra'], $r->user()->id);
        $this->registrar($e, 'Deu nome ao aparelho');

        return back()->with('success', "Aparelho chamado de \"{$e->nome}\". Os acessos dele (anteriores e próximos) aparecem com esse nome.");
    }

    public function nomearIp(Request $r, SessaoAcesso $sessao)
    {
        abort_unless($sessao->ip, 422);
        $d = $this->dados($r);
        $e = $this->servico->nomearIp($sessao->ip, trim($d['nome']), (bool) $d['da_aspra'], $r->user()->id);
        $this->registrar($e, 'Deu nome ao IP');

        return back()->with('success', "IP {$e->ip} chamado de \"{$e->nome}\".");
    }

    public function update(Request $r, EquipamentoAcesso $equipamento)
    {
        $d = $this->dados($r) + $r->validate(['observacao' => 'nullable|string|max:255']);
        $antes = $equipamento->only(['nome', 'da_aspra', 'observacao']);
        $equipamento->update(['nome' => trim($d['nome']), 'da_aspra' => (bool) $d['da_aspra'], 'observacao' => $d['observacao'] ?? null]);
        $this->registrar($equipamento, 'Alterou o nome do equipamento', $antes);

        return back()->with('success', 'Equipamento atualizado.');
    }

    public function ativar(Request $r, EquipamentoAcesso $equipamento)
    {
        $equipamento->update(['ativo' => !$equipamento->ativo]);
        $this->registrar($equipamento, $equipamento->ativo ? 'Voltou a reconhecer o equipamento' : 'Deixou de reconhecer o equipamento');

        return back()->with('success', $equipamento->ativo ? 'O equipamento volta a ser reconhecido nos próximos acessos.'
            : 'Os próximos acessos deste equipamento saem sem o nome (os anteriores continuam com ele).');
    }

    private function registrar(EquipamentoAcesso $e, string $acao, array $antes = []): void
    {
        $this->auditoria->registrar('configuracao', ['recurso_tipo' => 'EquipamentoAcesso', 'recurso_id' => $e->id,
            'recurso_descricao' => "{$acao}: {$e->nome}" . ($e->ip ? " (IP {$e->ip})" : '') . ($e->da_aspra ? ' – da ASPRA' : ' – pessoal'),
            'antes' => $antes ?: null, 'depois' => $e->only(['nome', 'da_aspra', 'ativo'])]);
    }
}
