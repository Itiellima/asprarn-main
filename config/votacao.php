<?php

return [
    // Perfis da votação obrigados a usar a verificação em duas etapas (além dos presidentes, que já são).
    // A Comissão Eleitoral emite a zerésima e faz a apuração.
    'perfis_2fa' => array_filter(array_map('trim', explode(',', (string) env('VOTACAO_2FA_PERFIS', 'comissao_eleitoral')))),

    // Nome que aparece no topo das telas do eleitor
    'entidade' => env('VOTACAO_ENTIDADE', 'ASPRA PM/RN – Associação dos Praças da Polícia Militar do Estado do Rio Grande do Norte'),
];
