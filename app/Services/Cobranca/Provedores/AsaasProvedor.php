<?php

namespace App\Services\Cobranca\Provedores;

use App\Models\Cobranca;
use App\Models\CobrancaConfig;
use DomainException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Asaas (API v3): cliente pelo CPF, cobrança com billingType UNDEFINED (o associado escolhe boleto, Pix ou cartão
 * na página do Asaas), linha digitável e Pix copia e cola. Chave em ASAAS_API_KEY; webhook com ASAAS_WEBHOOK_TOKEN.
 */
class AsaasProvedor implements Provedor
{
    private function http()
    {
        $chave = (string) config('services.asaas.key');
        if ($chave === '') {
            throw new DomainException('Falta a chave do Asaas no servidor (ASAAS_API_KEY).');
        }
        $base = CobrancaConfig::atual()->ambiente === 'producao' ? 'https://api.asaas.com/v3' : 'https://api-sandbox.asaas.com/v3';

        return Http::baseUrl($base)->timeout(30)->acceptJson()->withHeaders(['access_token' => $chave, 'User-Agent' => 'ASPRA-PMRN']);
    }

    private function cliente(Cobranca $c): string
    {
        $a = $c->associado;
        $cpf = preg_replace('/\D/', '', (string) $a->cpf);
        $busca = $this->http()->get('/customers', ['cpfCnpj' => $cpf]);
        if ($busca->successful() && ($id = $busca->json('data.0.id'))) {
            return $id;
        }
        $a->loadMissing('contato');
        $r = $this->http()->post('/customers', array_filter([
            'name' => $a->nome, 'cpfCnpj' => $cpf, 'externalReference' => 'associado-' . $a->id,
            'email' => $a->contato?->email, 'mobilePhone' => preg_replace('/\D/', '', (string) $a->contato?->tel_celular) ?: null,
            'notificationDisabled' => true,
        ]));
        if (!$r->successful()) {
            throw new DomainException('Asaas recusou o cliente: ' . Str::limit((string) $r->json('errors.0.description'), 150));
        }

        return (string) $r->json('id');
    }

    public function registrar(Cobranca $c): array
    {
        $tipo = $c->tipo;
        // Venda da loja: só a forma que o comprador escolheu
        $formas = $c->venda_id && $c->venda ? [$c->venda->forma] : ($tipo?->formas ?? []);
        $billing = count(array_intersect($formas, ['pix', 'boleto', 'cartao'])) === 1
            ? ['pix' => 'PIX', 'boleto' => 'BOLETO', 'cartao' => 'CREDIT_CARD'][array_values(array_intersect($formas, ['pix', 'boleto', 'cartao']))[0]]
            : 'UNDEFINED';
        $corpo = [
            'customer' => $this->cliente($c), 'billingType' => $billing, 'value' => (float) $c->valor,
            'dueDate' => $c->vencimento->toDateString(), 'description' => Str::limit($c->descricao, 480, ''),
            'externalReference' => 'cobranca-' . $c->id,
        ];
        // Cartão parcelado: o Asaas divide o total nas parcelas
        if ((int) $c->parcelas > 1) {
            unset($corpo['value']);
            $corpo['billingType'] = 'CREDIT_CARD';
            $corpo['installmentCount'] = (int) $c->parcelas;
            $corpo['totalValue'] = (float) $c->valor;
        }
        if ((float) $tipo?->multa_percentual > 0) {
            $corpo['fine'] = ['value' => (float) $tipo->multa_percentual, 'type' => 'PERCENTAGE'];
        }
        if ((float) $tipo?->juros_mes_percentual > 0) {
            $corpo['interest'] = ['value' => (float) $tipo->juros_mes_percentual];
        }
        $r = $this->http()->post('/payments', $corpo);
        if (!$r->successful()) {
            throw new DomainException('Asaas recusou a cobrança: ' . Str::limit((string) $r->json('errors.0.description'), 150));
        }
        $id = (string) $r->json('id');
        $dados = ['provedor_id' => $id, 'link_pagamento' => $r->json('invoiceUrl'), 'boleto_url' => $r->json('bankSlipUrl')];

        if (in_array('boleto', $formas, true)) {
            $linha = $this->http()->get("/payments/{$id}/identificationField");
            $dados['linha_digitavel'] = $linha->successful() ? $linha->json('identificationField') : null;
        }
        if (in_array('pix', $formas, true)) {
            $pix = $this->http()->get("/payments/{$id}/pixQrCode");
            if ($pix->successful()) {
                $dados['pix_copia_cola'] = $pix->json('payload');
                $dados['pix_qrcode'] = $pix->json('encodedImage');
            }
        }

        return $dados;
    }

    public function cancelar(Cobranca $c): void
    {
        if ($c->provedor_id) {
            $this->http()->delete("/payments/{$c->provedor_id}");
        }
    }
}
