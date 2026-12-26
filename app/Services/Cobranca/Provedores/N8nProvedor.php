<?php

namespace App\Services\Cobranca\Provedores;

use App\Models\Cobranca;
use DomainException;
use Illuminate\Support\Facades\Http;

/**
 * Qualquer banco, por meio do n8n: o sistema manda a cobrança para N8N_WEBHOOK_COBRANCA e o n8n devolve
 * {provedor_id, link_pagamento, boleto_url, linha_digitavel, pix_copia_cola, pix_qrcode}. Os pagamentos voltam em
 * POST /api/cobrancas/retorno (x-api-key) com {numero ou provedor_id, pago_em, valor_pago, forma}.
 */
class N8nProvedor implements Provedor
{
    public function registrar(Cobranca $c): array
    {
        $url = config('services.n8n.webhook_cobranca');
        if (!$url) {
            throw new DomainException('Falta o endereço do n8n para cobranças (N8N_WEBHOOK_COBRANCA).');
        }
        $a = $c->associado;
        $a->loadMissing(['contato', 'endereco']);
        $r = Http::timeout(60)->withHeaders(['x-api-key' => (string) config('services.n8n.token')])->post($url, [
            'acao' => 'registrar', 'numero' => $c->numero, 'valor' => (float) $c->valor, 'vencimento' => $c->vencimento->toDateString(),
            'descricao' => $c->descricao, 'formas' => $c->venda_id && $c->venda ? [$c->venda->forma] : ($c->tipo?->formas ?? []),
            'parcelas' => (int) ($c->parcelas ?: 1),
            'multa_percentual' => (float) $c->tipo?->multa_percentual, 'juros_mes_percentual' => (float) $c->tipo?->juros_mes_percentual,
            'pagador' => ['nome' => $a->nome, 'cpf' => preg_replace('/\D/', '', (string) $a->cpf), 'email' => $a->contato?->email,
                'celular' => $a->contato?->tel_celular, 'endereco' => $a->enderecoCompleto(), 'cep' => $a->endereco?->cep],
        ]);
        if (!$r->successful()) {
            throw new DomainException('O n8n não registrou a cobrança (erro ' . $r->status() . ').');
        }

        return array_intersect_key((array) $r->json(), array_flip(['provedor_id', 'link_pagamento', 'boleto_url', 'linha_digitavel', 'pix_copia_cola', 'pix_qrcode']));
    }

    public function cancelar(Cobranca $c): void
    {
        $url = config('services.n8n.webhook_cobranca');
        if ($url) {
            Http::timeout(30)->withHeaders(['x-api-key' => (string) config('services.n8n.token')])
                ->post($url, ['acao' => 'cancelar', 'numero' => $c->numero, 'provedor_id' => $c->provedor_id]);
        }
    }
}
