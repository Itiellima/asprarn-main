<?php

return [
    // Perfis do jurídico obrigados a usar a verificação em duas etapas (além dos presidentes, que já são).
    // Os advogados veem dados sigilosos dos casos.
    'perfis_2fa' => array_filter(array_map('trim', explode(',', (string) env('JURIDICO_2FA_PERFIS', 'advogado,coordenador_juridico')))),

    // Tamanho máximo de cada arquivo enviado (MB). O servidor aceita até 10 MB por arquivo (docker/php.ini).
    'max_upload_mb' => (int) env('JURIDICO_MAX_UPLOAD_MB', 10),

    // Tamanho máximo por arquivo na pasta para protocolo (MB) – ajuste ao limite do tribunal
    'max_arquivo_protocolo_mb' => (int) env('JURIDICO_MAX_ARQUIVO_PROTOCOLO_MB', 10),

    // Prazo padrão do link de triagem (dias)
    'dias_triagem' => (int) env('JURIDICO_DIAS_TRIAGEM', 15),
];
