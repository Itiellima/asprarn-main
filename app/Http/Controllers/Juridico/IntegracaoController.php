<?php

namespace App\Http\Controllers\Juridico;

use App\Http\Controllers\Controller;
use App\Models\Atendimento;
use App\Models\Juridico\Caso;
use App\Models\Whatsapp\Conversa;
use App\Services\Juridico\CasoService;
use App\Services\Whatsapp\AtendimentoService;
use DomainException;
use Illuminate\Http\Request;

/**
 * Unificação: o caso do Jurídico nasce de onde o associado foi atendido –
 * do atendimento marcado na agenda ou da conversa pelo WhatsApp – já com o associado e o histórico.
 * Também dá para ligar a um caso que já existe (pelo número JUR-.../ano).
 */
class IntegracaoController extends Controller
{
    public function __construct(private CasoService $casos)
    {
    }

    public function casoDoAtendimento(Request $request, Atendimento $atendimento)
    {
        abort_if($atendimento->caso_id, 409, 'Este atendimento já está ligado a um caso.');
        $atendimento->loadMissing('associado', 'advogado');

        $quando = $atendimento->data_hora?->format('d/m/Y H:i');
        $com = $atendimento->advogado?->nome;
        $historico = "Origem: atendimento da agenda em {$quando}" . ($com ? " com {$com}" : '') . '.'
            . ($atendimento->dependente_nome ? " Atendido: {$atendimento->dependente_nome} ({$atendimento->dependente_parentesco}), dependente do associado." : '')
            . ($atendimento->assunto ? "\nAssunto: {$atendimento->assunto}" : '');

        $responsaveis = $atendimento->advogado?->user_id ? [$atendimento->advogado->user_id => 'advogado'] : [];

        try {
            $caso = $this->criarOuLigar($request, $atendimento->associado_id ? [$atendimento->associado_id] : [], $responsaveis,
                $atendimento->assunto ?: 'Atendimento de ' . ($atendimento->associado?->nome ?? 'associado'), $historico);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $atendimento->forceFill(['caso_id' => $caso->id])->save();

        return redirect()->route('juridico.casos.show', $caso)->with('success', "Atendimento ligado ao caso {$caso->numero}.");
    }

    public function casoDaConversa(Request $request, Conversa $conversa, AtendimentoService $whatsapp)
    {
        abort_unless($whatsapp->podeVer($request->user(), $conversa), 403, 'Você não atende este setor.');
        abort_if($conversa->caso_id, 409, 'Esta conversa já está ligada a um caso.');
        $conversa->loadMissing('mensagens', 'canal', 'fila');

        // Conversa anexada ao caso (notas internas incluídas: o caso é visto só pela equipe)
        $linhas = $conversa->mensagens->whereIn('direcao', ['entrada', 'saida', 'nota'])->map(function ($m) use ($conversa) {
            $quem = match ($m->direcao) {
                'entrada' => $conversa->nome_contato ?: 'Associado',
                'nota' => 'Nota interna de ' . ($m->autor_nome ?: 'equipe'),
                default => $m->autor_nome ?: 'ASPRA',
            };

            return '[' . $m->created_at?->format('d/m H:i') . "] {$quem}: {$m->texto}";
        })->join("\n");
        $historico = "Origem: atendimento pelo WhatsApp {$conversa->numero} (número {$conversa->canal?->nome}, setor {$conversa->fila?->nome}, telefone {$conversa->telefoneFormatado()}).\n\nConversa:\n{$linhas}";

        try {
            $caso = $this->criarOuLigar($request, $conversa->associado_id ? [$conversa->associado_id] : [],
                [$request->user()->id => $request->user()->ehAdvogado() ? 'advogado' : null],
                'Atendimento pelo WhatsApp – ' . ($conversa->associado?->nome ?? $conversa->nome_contato ?? $conversa->telefoneFormatado()), $historico);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $conversa->forceFill(['caso_id' => $caso->id])->save();
        $whatsapp->registro($conversa, "Caso {$caso->numero} aberto no Jurídico por {$request->user()->name}.", $request->user());

        $aviso = $conversa->associado_id ? '' : ' A conversa não estava vinculada a um associado: inclua o associado no caso.';

        return redirect()->route('juridico.casos.show', $caso)->with('success', "Conversa ligada ao caso {$caso->numero}.{$aviso}");
    }

    /** Abre um caso novo (tipo + título) ou liga a um caso existente pelo número; grava a origem como andamento interno */
    private function criarOuLigar(Request $request, array $associados, array $responsaveis, string $tituloPadrao, string $historico): Caso
    {
        $dados = $request->validate([
            'acao' => ['required', 'in:novo,existente'],
            'tipo_id' => ['required_if:acao,novo', 'nullable', 'exists:jur_tipos_caso,id'],
            'titulo' => ['nullable', 'string', 'max:250'],
            'numero' => ['required_if:acao,existente', 'nullable', 'string', 'max:20'],
        ], ['tipo_id.required_if' => 'Escolha o tipo do caso.', 'numero.required_if' => 'Informe o número do caso (JUR-000000/ano).']);
        $u = $request->user();

        if ($dados['acao'] === 'existente') {
            $caso = Caso::where('numero', strtoupper(trim($dados['numero'])))->first();
            if (!$caso || !$this->casos->podeAgir($u, $caso)) {
                throw new DomainException('Caso não encontrado ou você não é responsável por ele.');
            }
            foreach ($associados as $id) {
                if (!$caso->associados()->whereKey($id)->exists()) {
                    $caso->associados()->attach($id, ['papel' => $caso->categoria === 'coletiva' ? 'substituido' : 'assistido']);
                }
            }
        } else {
            $caso = $this->casos->abrir($u, [
                'tipo_id' => $dados['tipo_id'], 'titulo' => ($dados['titulo'] ?? null) ?: mb_substr($tituloPadrao, 0, 250),
                'associados' => $associados, 'responsaveis' => array_filter($responsaveis, fn ($p, $id) => $id, ARRAY_FILTER_USE_BOTH),
            ]);
        }

        $this->casos->andamento($caso, 'nota', $historico, $u, false);

        return $caso;
    }
}
