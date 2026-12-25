<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IaConfiguracao extends Model
{
    protected $table = 'ia_configuracao';

    protected $guarded = ['id'];

    protected $casts = ['ativo' => 'boolean', 'mascarar_dados' => 'boolean', 'perfis' => 'array', 'funcoes' => 'array', 'conector_ativo' => 'boolean'];

    public const PROVEDORES = [
        'anthropic' => 'Claude (Anthropic)',
        'openai' => 'Outra IA compatível com a API da OpenAI (ChatGPT, Gemini, Llama local etc.)',
    ];

    public const FUNCOES = [
        'redigir' => ['Redigir documento', 'No Protocolo: escreve o texto do documento a partir do que a pessoa pedir'],
        'revisar' => ['Revisar texto', 'No Protocolo: corrige português, clareza e formalidade sem mudar o sentido'],
        'resumir_processo' => ['Resumir processo', 'No Protocolo: resumo do processo e dos andamentos'],
        'sugerir_resposta' => ['Sugerir resposta no WhatsApp', 'O atendente recebe uma sugestão, confere e envia com o nome dele'],
        'resumir_caso' => ['Resumir caso jurídico', 'No Jurídico: resumo do caso, etapa e andamentos'],
        'assistente' => ['Assistente da ASPRA', 'Tela de perguntas livres para a equipe (ofícios, e-mails, dúvidas)'],
    ];

    public static function atual(): self
    {
        return static::query()->firstOrCreate([], ['ativo' => false]);
    }
}
