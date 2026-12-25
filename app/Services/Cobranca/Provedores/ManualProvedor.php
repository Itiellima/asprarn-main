<?php

namespace App\Services\Cobranca\Provedores;

use App\Models\Cobranca;
use App\Models\CobrancaConfig;
use App\Support\PixEstatico;

/** Sem contrato: Pix com a chave da ASPRA (copia e cola no valor certo, com o número da cobrança) e transferência */
class ManualProvedor implements Provedor
{
    public function registrar(Cobranca $c): array
    {
        $cfg = CobrancaConfig::atual();
        if (!$cfg->pix_chave || !$c->tipo?->aceita('pix')) {
            return [];
        }

        return ['pix_copia_cola' => PixEstatico::gerar($cfg->pix_chave, $cfg->pix_recebedor ?: 'ASPRA PM RN', $cfg->pix_cidade ?: 'NATAL', (float) $c->valor,
            'ASPRA' . str_replace('/', '', $c->numero))];
    }

    public function cancelar(Cobranca $c): void
    {
    }
}
