<?php

namespace App\Services\Cobranca\Provedores;

use App\Models\Cobranca;

/**
 * Provedor de cobrança (banco ou instituição de pagamento). Para ligar outro banco direto pela API dele,
 * basta criar uma classe com estes dois métodos e registrá-la em CobrancaService::provedor().
 */
interface Provedor
{
    /** Registra a cobrança e devolve os dados para pagar: link_pagamento, boleto_url, linha_digitavel, pix_copia_cola, pix_qrcode, provedor_id */
    public function registrar(Cobranca $c): array;

    /** Cancela no provedor (se ele tiver a cobrança) */
    public function cancelar(Cobranca $c): void;
}
