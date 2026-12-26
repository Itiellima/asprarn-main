<?php

namespace App\Services\Cobranca;

use App\Models\Associado;
use App\Models\Cobranca;
use App\Models\CobrancaConfig;
use App\Models\CobrancaTipo;
use App\Models\FolhaConsignacaoItem;
use App\Models\Notificacao;
use App\Models\Pagamento;
use App\Models\User;
use App\Services\AuditoriaService;
use App\Services\Cobranca\Provedores\AsaasProvedor;
use App\Services\Cobranca\Provedores\ManualProvedor;
use App\Services\Cobranca\Provedores\N8nProvedor;
use App\Services\Cobranca\Provedores\Provedor;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Cobranças aos associados: mensalidade social e outras despesas, com o preço do tipo (editável).
 * Ao pagar (aviso do provedor, extrato OFX ou baixa manual), vira um Pagamento do associado
 * — e, por ele, a receita no financeiro — e o associado é avisado na Minha Página.
 */
class CobrancaService
{
    public function __construct(private AuditoriaService $auditoria)
    {
    }

    public function provedor(?string $nome = null): Provedor
    {
        return match ($nome ?? CobrancaConfig::atual()->provedor) {
            'asaas' => app(AsaasProvedor::class),
            'n8n' => app(N8nProvedor::class),
            default => app(ManualProvedor::class),
        };
    }

    public function criar(User $u, Associado $a, CobrancaTipo $tipo, array $dados): Cobranca
    {
        if (!$tipo->ativo) {
            throw new DomainException("O tipo \"{$tipo->nome}\" está desativado.");
        }
        $valor = (float) ($dados['valor'] ?? $tipo->valor);
        if ($valor <= 0) {
            throw new DomainException("Informe o valor (o tipo \"{$tipo->nome}\" está sem preço em Cobranças → Tipos e preços).");
        }
        $competencia = !empty($dados['competencia']) ? Carbon::parse($dados['competencia'])->startOfMonth() : null;
        $vencimento = !empty($dados['vencimento']) ? Carbon::parse($dados['vencimento'])
            : ($competencia ?? now())->copy()->startOfMonth()->addDays(max(1, $tipo->dia_vencimento) - 1);
        if ($tipo->gera_mensalidade && $competencia) {
            $jaPagou = Pagamento::where('associado_id', $a->id)->where('tipo', 'mensalidade')->where('status', 'pago')
                ->whereDate('mes_referencia', $competencia->toDateString())->exists();
            $jaCobrado = Cobranca::where('associado_id', $a->id)->where('tipo_id', $tipo->id)->whereIn('status', ['pendente', 'paga'])
                ->whereDate('competencia', $competencia->toDateString())->exists();
            if ($jaPagou || $jaCobrado) {
                throw new DomainException("{$a->nome} já tem a mensalidade de {$competencia->format('m/Y')} " . ($jaPagou ? 'paga.' : 'cobrada.'));
            }
        }
        $cfg = CobrancaConfig::atual();

        $c = DB::transaction(function () use ($u, $a, $tipo, $dados, $valor, $competencia, $vencimento, $cfg) {
            $ano = (int) now()->year;
            $seq = (int) Cobranca::where('ano', $ano)->lockForUpdate()->max('sequencial') + 1;

            return Cobranca::create([
                'ano' => $ano, 'sequencial' => $seq, 'numero' => str_pad((string) $seq, 6, '0', STR_PAD_LEFT) . "/{$ano}",
                'associado_id' => $a->id, 'tipo_id' => $tipo->id,
                'descricao' => mb_substr(trim($dados['descricao'] ?? '') ?: $tipo->nome . ($competencia ? ' ' . $competencia->format('m/Y') : ''), 0, 300),
                'valor' => $valor, 'vencimento' => $vencimento->toDateString(), 'competencia' => $competencia?->toDateString(),
                'status' => 'pendente', 'provedor' => $cfg->provedor, 'criado_por' => $u->id,
                'parcelas' => max(1, min(12, (int) ($dados['parcelas'] ?? 1))), 'venda_id' => $dados['venda_id'] ?? null,
            ]);
        });

        $this->registrarNoProvedor($c);

        return $c->fresh();
    }

    /** Manda para o banco/provedor. Se falhar, a cobrança fica no sistema com o erro e pode ser reenviada. */
    public function registrarNoProvedor(Cobranca $c): void
    {
        try {
            $dados = $this->provedor($c->provedor)->registrar($c->loadMissing(['tipo', 'associado']));
            $c->update(array_filter($dados, fn ($v) => $v !== null) + ['erro_provedor' => null]);
        } catch (Throwable $e) {
            $c->update(['erro_provedor' => Str::limit($e->getMessage(), 290)]);
        }
    }

    /**
     * Gera a cobrança de um tipo para muitos associados de uma vez (ex.: mensalidade de março para quem não
     * paga pela folha do governo). Devolve [criadas, puladas => [motivo => quantidade]].
     */
    public function gerarLote(User $u, CobrancaTipo $tipo, array $filtro): array
    {
        $competencia = !empty($filtro['competencia']) ? Carbon::parse($filtro['competencia'])->startOfMonth() : null;
        $semFolha = !empty($filtro['sem_folha']);
        // Quem veio descontado na última folha do governo importada (MySQL não aceita LIMIT dentro de IN)
        $ultimaFolha = $semFolha ? DB::table('folhas_consignacao')->max('id') : null;
        $comFolha = $ultimaFolha ? FolhaConsignacaoItem::query()->where('folha_id', $ultimaFolha)->whereNotNull('associado_id')
            ->pluck('associado_id')->flip() : collect();

        $alvos = Associado::query()->whereNull('desfiliado_em')
            ->when(!empty($filtro['regional_id']), fn ($q) => $q->where('regional_id', $filtro['regional_id']))
            ->when(!empty($filtro['situacao_militar']), fn ($q) => $q->where('situacao_militar', $filtro['situacao_militar']))
            ->when(!empty($filtro['categorias']), fn ($q) => $q->whereIn('categoria', $filtro['categorias']))
            ->orderBy('id')->get();

        $criadas = 0;
        $puladas = [];
        foreach ($alvos as $a) {
            if ($semFolha && $comFolha->has($a->id)) {
                $puladas['paga pela folha do governo'] = ($puladas['paga pela folha do governo'] ?? 0) + 1;
                continue;
            }
            try {
                $this->criar($u, $a, $tipo, ['competencia' => $competencia?->toDateString(), 'vencimento' => $filtro['vencimento'] ?? null, 'valor' => $filtro['valor'] ?? null]);
                $criadas++;
            } catch (DomainException $e) {
                $motivo = str_contains($e->getMessage(), 'já tem') ? 'já paga ou já cobrada' : $e->getMessage();
                $puladas[$motivo] = ($puladas[$motivo] ?? 0) + 1;
            }
        }
        $this->auditoria->registrar('criado', ['recurso_tipo' => 'Cobranca', 'recurso_id' => null,
            'recurso_descricao' => "Cobranças em lote: {$tipo->nome}" . ($competencia ? ' ' . $competencia->format('m/Y') : '') . " – {$criadas} criada(s)"]);

        return ['criadas' => $criadas, 'puladas' => $puladas];
    }

    /** Baixa: registra o pagamento do associado (e a receita) e avisa o associado */
    public function baixar(Cobranca $c, array $dados, ?User $u = null, string $origem = 'manual'): Cobranca
    {
        if ($c->status === 'paga') {
            return $c;
        }
        if ($c->status === 'cancelada') {
            throw new DomainException("A cobrança {$c->numero} está cancelada.");
        }
        $pagoEm = Carbon::parse($dados['pago_em'] ?? now());
        $valor = (float) ($dados['valor_pago'] ?? $c->valor);
        $forma = $dados['forma'] ?? null;

        DB::transaction(function () use ($c, $pagoEm, $valor, $forma, $u, $origem) {
            $c->loadMissing(['tipo', 'associado']);
            $tipoPag = $c->tipo?->gera_mensalidade ? 'mensalidade' : Str::limit(Str::slug($c->tipo?->nome ?? 'cobranca', '_'), 40, '');
            $mes = ($c->competencia ?? $c->vencimento)->copy()->startOfMonth();
            $pagamento = null;
            // Venda da loja: cada venda é um pagamento próprio (pode haver várias no mesmo mês)
            $existente = $c->venda_id ? null : Pagamento::where('associado_id', $c->associado_id)->where('tipo', $tipoPag)->whereDate('mes_referencia', $mes->toDateString())->first();
            if (!$existente) {
                $pagamento = Pagamento::create([
                    'associado_id' => $c->associado_id, 'associado_nome' => $c->associado?->nome, 'associado_cpf' => $c->associado?->cpf,
                    'valor' => $valor, 'data_pagamento' => $pagoEm->toDateString(), 'mes_referencia' => $mes->toDateString(),
                    'metodo_pagamento' => $forma ?: 'cobranca', 'tipo' => $tipoPag, 'status' => 'pago', 'numero_documento' => $c->numero,
                    'origem' => 'cobranca', 'user_id' => $u?->id, 'observacao' => "Cobrança {$c->numero}",
                ]);
            }
            $c->update(['status' => 'paga', 'pago_em' => $pagoEm->toDateString(), 'valor_pago' => $valor, 'forma_pagamento' => $forma,
                'baixa_origem' => $origem, 'baixado_por' => $u?->id, 'pagamento_id' => $pagamento?->id ?? $existente?->id,
                'observacao' => $existente ? trim(($c->observacao ?? '') . ' Já havia pagamento registrado deste mês; confira se houve pagamento em dobro.') : $c->observacao]);
            if ($c->venda_id) {
                \App\Models\Loja\Venda::whereKey($c->venda_id)->where('status', 'pendente')->update(['status' => 'paga', 'paga_em' => now()]);
            }
            Notificacao::create(['associado_id' => $c->associado_id, 'titulo' => 'Pagamento recebido',
                'mensagem' => "Recebemos o pagamento de \"{$c->descricao}\" (R$ " . number_format($valor, 2, ',', '.') . "). Obrigado!", 'lida' => false]);
        });

        return $c->fresh();
    }

    public function cancelar(User $u, Cobranca $c, string $motivo): void
    {
        if ($c->status !== 'pendente') {
            throw new DomainException('Só cobranças em aberto podem ser canceladas.');
        }
        try {
            $this->provedor($c->provedor)->cancelar($c);
        } catch (Throwable $e) {
            // cancela aqui mesmo assim; o erro fica anotado
            $motivo .= ' (o provedor não confirmou o cancelamento: ' . Str::limit($e->getMessage(), 100) . ')';
        }
        $c->update(['status' => 'cancelada', 'observacao' => mb_substr(trim(($c->observacao ?? '') . ' Cancelada: ' . $motivo), 0, 500)]);
    }

    /** Aviso do Asaas (webhook). Devolve o que foi feito, para o registro. */
    public function avisoAsaas(array $evento): string
    {
        $p = $evento['payment'] ?? [];
        $c = Cobranca::where('provedor_id', $p['id'] ?? '')->first()
            ?? (preg_match('/^cobranca-(\d+)$/', (string) ($p['externalReference'] ?? ''), $m) ? Cobranca::find($m[1]) : null);
        if (!$c) {
            return 'cobrança não encontrada';
        }

        return match ($evento['event'] ?? '') {
            'PAYMENT_RECEIVED', 'PAYMENT_CONFIRMED' => $this->baixar($c, ['pago_em' => $p['paymentDate'] ?? $p['confirmedDate'] ?? now()->toDateString(),
                'valor_pago' => $p['value'] ?? $c->valor, 'forma' => ['PIX' => 'pix', 'BOLETO' => 'boleto', 'CREDIT_CARD' => 'cartao'][$p['billingType'] ?? ''] ?? null], null, 'provedor')->numero . ' baixada',
            'PAYMENT_DELETED' => tap('cancelada no Asaas', fn () => $c->status === 'pendente' ? $c->update(['status' => 'cancelada', 'observacao' => 'Removida no Asaas']) : null),
            default => 'evento ignorado',
        };
    }

    /** Retorno do n8n (qualquer banco) */
    public function retornoN8n(array $d): string
    {
        $c = !empty($d['numero']) ? Cobranca::where('numero', $d['numero'])->first() : Cobranca::where('provedor_id', $d['provedor_id'] ?? '')->first();
        if (!$c) {
            return 'cobrança não encontrada';
        }
        if (($d['status'] ?? 'paga') === 'cancelada') {
            if ($c->status === 'pendente') {
                $c->update(['status' => 'cancelada', 'observacao' => 'Cancelada no banco']);
            }

            return 'cancelada';
        }

        return $this->baixar($c, ['pago_em' => $d['pago_em'] ?? null, 'valor_pago' => $d['valor_pago'] ?? null, 'forma' => $d['forma'] ?? null], null, 'provedor')->numero . ' baixada';
    }
}
