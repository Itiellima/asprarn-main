<?php

namespace App\Services\Loja;

use App\Models\Associado;
use App\Models\CobrancaConfig;
use App\Models\CobrancaTipo;
use App\Models\Loja\Produto;
use App\Models\Loja\Venda;
use App\Models\User;
use App\Services\AuditoriaService;
use App\Services\Cobranca\CobrancaService;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Loja da ASPRA: venda de brindes e artigos com estoque.
 * - Balcão (equipe): para associado ou outro comprador; dinheiro/maquininha já entram pagos.
 * - Pix, boleto, cartão (com parcelas) e transferência geram uma cobrança no banco/provedor; ao pagar, a venda fica paga.
 * - Minha Página: o associado compra e paga pela cobrança gerada.
 */
class LojaService
{
    public function __construct(private CobrancaService $cobrancas, private AuditoriaService $auditoria) {}

    /** Quem vende e cuida dos produtos: Presidência, Financeiro e os setores Financeiro/Administrativo */
    public function podeVender(User $u): bool
    {
        if ($u->hasAnyRole(['presidente', 'presidente_deliberativo', 'financeiro'])) {
            return true;
        }

        return $u->hasRole('membro_setor') && $u->unidadesProtocolo()->whereIn('sigla', ['FIN', 'DADM'])->exists();
    }

    /** Formas oferecidas ao associado na Minha Página (cartão só se houver banco/provedor que gere o link) */
    public function formasOnline(): array
    {
        $cfg = CobrancaConfig::atual();
        $formas = ['pix' => 'Pix', 'boleto' => 'Boleto'];
        if ($cfg->provedor === 'manual') {
            $formas = $cfg->pix_chave ? ['pix' => 'Pix'] : [];
            if ($cfg->dados_transferencia) {
                $formas['transferencia'] = 'Transferência';
            }

            return $formas;
        }

        return $formas + ['cartao' => 'Cartão de crédito', 'transferencia' => 'Transferência'];
    }

    /**
     * $d: associado_id | comprador_nome/comprador_cpf/comprador_telefone, itens [[produto_id, quantidade, personalizacao]],
     *     forma, parcelas, observacao, origem.
     */
    public function vender(User $u, array $d): Venda
    {
        $origem = $d['origem'] ?? 'balcao';
        if ($origem === 'balcao' && !$this->podeVender($u)) {
            throw new DomainException('Você não está autorizado a registrar vendas.');
        }
        $associado = !empty($d['associado_id']) ? Associado::withoutGlobalScopes()->find($d['associado_id']) : null;
        $forma = $d['forma'] ?? '';
        if (!array_key_exists($forma, Venda::FORMAS)) {
            throw new DomainException('Escolha a forma de pagamento.');
        }
        if ($origem === 'loja' && !array_key_exists($forma, $this->formasOnline())) {
            throw new DomainException('Esta forma de pagamento não está disponível pela Minha Página.');
        }
        if (!$associado && !in_array($forma, Venda::FORMAS_BALCAO, true)) {
            throw new DomainException('Para quem não é associado, a venda é paga no balcão (dinheiro ou maquininha).');
        }
        if (!$associado && blank($d['comprador_nome'] ?? null)) {
            throw new DomainException('Informe o nome do comprador.');
        }
        $itens = collect($d['itens'] ?? [])->filter(fn ($i) => !empty($i['produto_id']) && (int) ($i['quantidade'] ?? 0) > 0)->values();
        if ($itens->isEmpty()) {
            throw new DomainException('Escolha ao menos um produto.');
        }

        $venda = DB::transaction(function () use ($u, $d, $associado, $forma, $itens, $origem) {
            $produtos = Produto::whereIn('id', $itens->pluck('produto_id'))->lockForUpdate()->get()->keyBy('id');
            $total = 0;
            $maxParcelas = 12;
            $linhas = [];
            foreach ($itens as $i) {
                $p = $produtos[$i['produto_id']] ?? null;
                $qtd = (int) $i['quantidade'];
                if (!$p || !$p->ativo || ($origem === 'loja' && !$p->na_loja)) {
                    throw new DomainException('Produto indisponível.');
                }
                if (!$p->disponivel($qtd)) {
                    throw new DomainException("Estoque insuficiente de \"{$p->nome}\" (restam {$p->estoque}).");
                }
                $preco = $p->precoPara((bool) $associado);
                $subtotal = round($preco * $qtd, 2);
                $total += $subtotal;
                $maxParcelas = min($maxParcelas, max(1, (int) $p->parcelas_max));
                $linhas[] = ['produto' => $p, 'qtd' => $qtd, 'preco' => $preco, 'subtotal' => $subtotal, 'personalizacao' => $i['personalizacao'] ?? null];
            }
            // Parcelas: só no cartão, até o máximo do produto que menos permite e respeitando a parcela mínima
            $minimo = $produtos->max(fn ($p) => (float) $p->parcela_minima);
            if ($minimo > 0) {
                $maxParcelas = min($maxParcelas, max(1, (int) floor($total / $minimo)));
            }
            $parcelas = in_array($forma, ['cartao', 'maquininha'], true) ? max(1, (int) ($d['parcelas'] ?? 1)) : 1;
            if ($parcelas > $maxParcelas) {
                throw new DomainException("Esta compra pode ser parcelada em até {$maxParcelas}x.");
            }

            $ano = (int) now()->year;
            $seq = (int) Venda::where('ano', $ano)->lockForUpdate()->max('sequencial') + 1;
            $balcao = in_array($forma, Venda::FORMAS_BALCAO, true);
            $venda = Venda::create([
                'ano' => $ano, 'sequencial' => $seq, 'numero' => sprintf('VEN-%06d/%d', $seq, $ano),
                'associado_id' => $associado?->id,
                'comprador_nome' => $associado ? null : mb_substr(trim($d['comprador_nome']), 0, 150),
                'comprador_cpf' => $associado ? null : (preg_replace('/\D/', '', (string) ($d['comprador_cpf'] ?? '')) ?: null),
                'comprador_telefone' => $associado ? null : ($d['comprador_telefone'] ?? null),
                'total' => round($total, 2), 'forma' => $forma, 'parcelas' => $parcelas, 'origem' => $origem,
                'status' => $balcao ? 'paga' : 'pendente', 'paga_em' => $balcao ? now() : null,
                'vendido_por' => $u->id, 'observacao' => $d['observacao'] ?? null,
            ]);
            foreach ($linhas as $l) {
                $venda->itens()->create(['produto_id' => $l['produto']->id, 'descricao' => $l['produto']->nome, 'quantidade' => $l['qtd'],
                    'preco_unitario' => $l['preco'], 'subtotal' => $l['subtotal'], 'personalizacao' => $l['personalizacao'] ? mb_substr($l['personalizacao'], 0, 200) : null]);
                if ($l['produto']->estoque !== null && !$l['produto']->sob_encomenda) {
                    $l['produto']->decrement('estoque', $l['qtd']);
                }
            }

            return $venda;
        });

        // Pix, boleto, cartão e transferência: cobrança no banco/provedor (o associado paga pela Minha Página)
        if ($venda->status === 'pendente') {
            $tipo = CobrancaTipo::where('nome', 'Venda da loja')->first();
            $resumo = $venda->itens->map(fn ($i) => $i->quantidade . 'x ' . $i->descricao)->join(', ');
            $c = $this->cobrancas->criar($u, $associado, $tipo, [
                'valor' => $venda->total, 'vencimento' => now()->addDays(3)->toDateString(), 'parcelas' => $venda->parcelas,
                'venda_id' => $venda->id, 'descricao' => "Loja ASPRA {$venda->numero}: {$resumo}",
            ]);
            $venda->update(['cobranca_id' => $c->id]);
        }
        $this->auditoria->registrar('loja_venda', ['venda' => $venda->numero, 'total' => (float) $venda->total, 'forma' => $venda->formaDescricao(), 'origem' => $origem], $u);

        return $venda->fresh(['itens', 'cobranca']);
    }

    public function cancelar(User $u, Venda $v, string $motivo): void
    {
        if (!$this->podeVender($u) && !($v->origem === 'loja' && $v->status === 'pendente' && $u->associado_id === $v->associado_id)) {
            throw new DomainException('Você não pode cancelar esta venda.');
        }
        if ($v->status === 'cancelada') {
            throw new DomainException('Esta venda já está cancelada.');
        }
        if ($v->status === 'paga' && !$this->podeVender($u)) {
            throw new DomainException('Venda já paga: fale com a ASPRA.');
        }
        DB::transaction(function () use ($u, $v, $motivo) {
            foreach ($v->itens as $i) {
                if ($i->produto && $i->produto->estoque !== null && !$i->produto->sob_encomenda) {
                    $i->produto->increment('estoque', $i->quantidade); // devolve ao estoque
                }
            }
            if ($v->cobranca && $v->cobranca->status === 'pendente') {
                $this->cobrancas->cancelar($u, $v->cobranca, 'Venda cancelada: ' . $motivo);
            }
            $v->update(['status' => 'cancelada', 'cancelada_por' => $u->id, 'motivo_cancelamento' => mb_substr($motivo, 0, 300)]);
        });
        $this->auditoria->registrar('loja_venda_cancelada', ['venda' => $v->numero, 'motivo' => $motivo, 'estava_paga' => $v->getOriginal('status') === 'paga'], $u);
    }

    public function entregar(User $u, Venda $v): void
    {
        if (!$this->podeVender($u)) {
            throw new DomainException('Você não está autorizado.');
        }
        if ($v->status !== 'paga') {
            throw new DomainException('Só se entrega venda paga.');
        }
        $v->update(['entregue_em' => now(), 'entregue_por' => $u->id]);
    }
}
