<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Services\Financeiro\LancamentoService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

class Pagamento extends Model
{
    use Auditavel;

    //
    protected $fillable = [
        'associado_id',
        'associado_nome',
        'associado_cpf',
        'valor',
        'data_pagamento',
        'mes_referencia',
        'metodo_pagamento',
        'tipo',
        'status',
        'numero_documento',
        'origem',
        'user_id',
        'observacao',
    ];

    protected $casts = [
        'valor' => 'decimal:2',
        'data_pagamento' => 'date',
        'mes_referencia' => 'date',
    ];

    protected static function booted()
    {
        // Mês já enviado ao Conselho Fiscal (prestação de contas) não aceita mudança no que foi pago nele:
        // nem pagamento novo com data daquele mês, nem editar ou apagar um pagamento de lá.
        static::saving(function (Pagamento $pagamento) {
            if ($pagamento->exists && !$pagamento->isDirty(['status', 'data_pagamento', 'valor', 'tipo'])) {
                return;
            }

            $lancamentos = app(LancamentoService::class);

            if ($pagamento->exists && $pagamento->getOriginal('status') === 'pago') {
                $lancamentos->exigirMesAberto($pagamento->getRawOriginal('data_pagamento'));
            }

            if ($pagamento->status === 'pago') {
                $lancamentos->exigirMesAberto($pagamento->data_pagamento);
            }
        });

        static::deleting(function (Pagamento $pagamento) {
            if ($pagamento->getOriginal('status') === 'pago') {
                app(LancamentoService::class)->exigirMesAberto($pagamento->getRawOriginal('data_pagamento'));
            }
        });

        // Mantém a receita do financeiro sempre igual ao pagamento.
        // Pagamento de antes do início do financeiro no sistema é só histórico (quem pagou): não vira receita.
        static::saved(function (Pagamento $pagamento) {
            if ($pagamento->historico()) {
                return;
            }
            app(LancamentoService::class)->sincronizarPagamento($pagamento);
        });

        static::deleted(function (Pagamento $pagamento) {
            app(LancamentoService::class)->removerPagamento($pagamento);
        });
    }

    /** Antes de FINANCEIRO_INICIO: serve só para saber quem pagou */
    public function historico(): bool
    {
        return \App\Support\InicioFinanceiro::ehHistorico($this->data_pagamento);
    }

    public function lancamento()
    {
        return $this->hasOne(FinanceiroLancamento::class, 'origem_id')
            ->where('origem', FinanceiroLancamento::ORIGEM_PAGAMENTO);
    }

    public function associado()
    {
        return $this->belongsTo(Associado::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Já há pagamento desse tipo para o associado no mês? Regra usada pelo pagamento
     * manual e pela importação do CSV (um pagamento por tipo e mês de referência).
     */
    public static function existeNoMes(int $associadoId, string $tipo, CarbonInterface $mesReferencia, ?int $ignorarId = null): bool
    {
        return static::where('associado_id', $associadoId)
            ->where('tipo', $tipo)
            ->whereDate('mes_referencia', $mesReferencia->toDateString())
            ->when($ignorarId, fn ($q) => $q->whereKeyNot($ignorarId))
            ->exists();
    }
}
