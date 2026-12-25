<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IaConfiguracao extends Model
{
    protected $table = 'ia_configuracao';

    protected $guarded = ['id'];

    protected $casts = ['ativo' => 'boolean', 'mascarar_dados' => 'boolean', 'perfis' => 'array', 'funcoes' => 'array', 'conector_ativo' => 'boolean', 'perfis_liberam_dados' => 'array'];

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
        'redigir_peca' => ['Redigir peça jurídica', 'No Jurídico: petição, recurso, defesa, requerimento… com os dados do associado preenchidos pelo próprio sistema'],
        'assistente' => ['Assistente da ASPRA', 'Tela de perguntas livres para a equipe (ofícios, e-mails, dúvidas)'],
    ];

    /** Níveis de segurança dos dados dos associados na IA (assistente e conector) */
    public const NIVEIS = [
        1 => ['Nível 1 – máximo (recomendado)', 'Nenhum dado pessoal vai para a IA: nas peças ela usa marcadores e o sistema preenche depois. Nos resumos, nomes, CPF, telefone e e-mail viram marcadores. No conector, o Claude vê só nome, graduação, situação e regional.'],
        2 => ['Nível 2 – dados funcionais', 'Além do nível 1, podem ir para a IA o nome, a graduação, a matrícula, a OPM e a situação militar. CPF, RG, endereço, contatos, filiação e nascimento nunca vão.'],
    ];

    public const DADOS_NUNCA = ['associado.cpf', 'associado.rg', 'associado.org_expedidor', 'associado.dt_nasc', 'associado.estado_civil', 'associado.nome_mae',
        'associado.nome_pai', 'associado.endereco', 'associado.logradouro', 'associado.numero', 'associado.bairro', 'associado.cidade', 'associado.uf',
        'associado.cep', 'associado.celular', 'associado.email', 'associados.lista'];

    /** Pode liberar, caso a caso, os dados pessoais de um associado para a IA? (setor, diretor, conselheiro, advogado…) */
    public function podeLiberar(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole($this->perfis_liberam_dados ?? []) && $user->hasAnyRole($this->perfis ?? []);
    }

    public function nivel(): int
    {
        return in_array((int) ($this->nivel_dados ?? 1), array_keys(self::NIVEIS), true) ? (int) $this->nivel_dados : 1;
    }

    public static function atual(): self
    {
        return static::query()->firstOrCreate([], ['ativo' => false]);
    }
}
