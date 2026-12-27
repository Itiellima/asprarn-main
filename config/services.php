<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'n8n' => [
        // Mesma chave usada no header x-api-key nas chamadas entre Laravel e n8n
        'token' => env('N8N_API_KEY'),
        // Webhook do n8n que envia por WhatsApp os avisos do Protocolo (fila EnviarAvisoProtocolo)
        'webhook_protocolo' => env('N8N_WEBHOOK_PROTOCOLO'),
        // Webhook do n8n que envia as mensagens do Atendimento por WhatsApp (recebe instancia, numero, mensagem)
        'webhook_whatsapp' => env('N8N_WEBHOOK_WHATSAPP'),
        // Webhook do n8n que avisa os associados das publicações do Protocolo (recebe canal email|whatsapp, nome, email, numero, instancia, titulo, mensagem, link)
        'webhook_comunicado' => env('N8N_WEBHOOK_COMUNICADO'),
        // Webhook do n8n que registra/cancela cobranças no banco da ASPRA (provedor "Outro banco (pelo n8n)")
        'webhook_cobranca' => env('N8N_WEBHOOK_COBRANCA'),
    ],

    // Consulta pública de processos do CNJ (DataJud): chave pública divulgada pelo CNJ (wiki do DataJud)
    'datajud' => [
        'key' => env('DATAJUD_API_KEY'),
    ],

    // Cobranças pelo Asaas (Financeiro → Cobranças → Configurar). A chave começa com $ : no .env, use aspas simples.
    'asaas' => [
        'key' => env('ASAAS_API_KEY'),
        'webhook_token' => env('ASAAS_WEBHOOK_TOKEN'),
    ],

    // Assistente de IA da equipe (Administração → Inteligência artificial). A chave fica só aqui, no .env.
    // Claude: chave da API criada em console.anthropic.com. Outra IA: qualquer serviço compatível com a API da OpenAI.
    'ia' => [
        'anthropic_key' => env('IA_ANTHROPIC_KEY'),
        'openai_key' => env('IA_OPENAI_KEY'),
        'openai_url' => env('IA_OPENAI_URL', 'https://api.openai.com/v1'),
    ],

    'instagram' => [
        'token' => env('INSTAGRAM_ACCESS_TOKEN'),
        'user_id' => env('INSTAGRAM_USER_ID'),
    ],

    /*
     * Ruk SiGN (assinatura digital). A chave fica SÓ no .env do servidor, nunca no banco nem no código.
     * Documentação: https://sign-server-simba.ruk.com.br/docs/
     * RUK_SIGN_CONTA: "user" (chave de usuário) ou "customer" (chave de empresa) – define as rotas de consulta.
     */
    'ruk_sign' => [
        'url' => env('RUK_SIGN_URL', 'https://sign-server-simba.ruk.com.br'),
        'key' => env('RUK_SIGN_API_KEY'),
        'conta' => env('RUK_SIGN_CONTA', 'user'),
        'timeout' => (int) env('RUK_SIGN_TIMEOUT', 60),
    ],

    // Videoatendimento (WebRTC). STUN público por padrão; para associados em 4G/CGNAT, configure um TURN (ex.: coturn no Easypanel)
    'video' => [
        'stun' => env('VIDEO_STUN', 'stun:stun.l.google.com:19302,stun:stun.cloudflare.com:3478'),
        'turn_url' => env('VIDEO_TURN_URL'),
        'turn_usuario' => env('VIDEO_TURN_USUARIO'),
        'turn_senha' => env('VIDEO_TURN_SENHA'),
        // Reunião ampla (até 20 pessoas): endereço do servidor de vídeo próprio da ASPRA (ex.: https://video.asprarn.com.br).
        // Vazio = a reunião ampla usa o link do Google Meet/Zoom informado por quem marca.
        'servidor_reunioes' => env('VIDEO_SERVIDOR_REUNIOES'),
    ],

    // Notificação no celular (Web Push). Gere com: php artisan aspra:gerar-chaves-app
    'webpush' => [
        'publica' => env('VAPID_PUBLIC_KEY'),
        'privada' => env('VAPID_PRIVATE_KEY'),
        'assunto' => env('VAPID_SUBJECT', 'mailto:contato@asprarn.com.br'),
    ],

];
