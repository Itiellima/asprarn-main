<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ProtocoloUnidade extends Model
{
    use Auditavel;

    protected $table = 'protocolo_unidades';

    protected $guarded = ['id'];

    protected $casts = ['ativa' => 'boolean', 'recebe_do_associado' => 'boolean', 'cargos' => 'array', 'timbre_mostrar_departamento' => 'boolean', 'timbre_mostrar_instagram' => 'boolean'];

    /** Contatos padrão do rodapé do timbre (atendimento administrativo da ASPRA) */
    public const TIMBRE_PADRAO = [
        'emails' => 'contatoasprarn@gmail.com',
        'telefones' => '(84) 98823-0100',
        'instagram' => '@associacaosdospracas',
        'site' => 'www.asprarn.com.br',
    ];

    /**
     * Dados do timbre deste setor, com os padrões da ASPRA no que estiver vazio.
     * $mostrarDepartamento: escolha do documento (null = padrão do setor).
     */
    public function timbre(?bool $mostrarDepartamento = null): array
    {
        $lista = fn (?string $v, string $padrao) => array_values(array_filter(array_map('trim', preg_split('/[,;\n]+/', $v ?: $padrao))));

        return [
            // O modelo do Jurídico (brasão com a balança) é só do Departamento Jurídico; os demais usam o geral
            'brasao' => $this->usaModeloJuridico() ? 'juridico' : 'geral',
            'departamento' => ($mostrarDepartamento ?? $this->timbre_mostrar_departamento ?? true)
                ? ($this->timbre_departamento ?: $this->nome) : null,
            'emails' => array_slice($lista($this->timbre_emails, self::TIMBRE_PADRAO['emails']), 0, 2),
            'telefones' => array_slice($lista($this->timbre_telefones, self::TIMBRE_PADRAO['telefones']), 0, 2),
            'instagram' => ($this->timbre_mostrar_instagram ?? true) ? ($this->timbre_instagram ?: self::TIMBRE_PADRAO['instagram']) : null,
            'site' => self::TIMBRE_PADRAO['site'],
        ];
    }

    /** Só o Departamento Jurídico (sigla JUR) usa o timbre com a balança */
    public function usaModeloJuridico(): bool
    {
        return $this->sigla === 'JUR';
    }

    public const TIPOS = ['diretoria' => 'Diretoria', 'secretaria' => 'Secretaria', 'assessoria' => 'Assessoria', 'apoio' => 'Órgão de apoio',
        'conselho' => 'Conselho / colegiado', 'regional' => 'Regional', 'setor' => 'Setor'];

    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'protocolo_unidade_user', 'unidade_id', 'user_id');
    }

    public function regional(): BelongsTo
    {
        return $this->belongsTo(Regional::class);
    }

    public function rotulo(): string
    {
        return "{$this->sigla} – {$this->nome}";
    }

    public function descricaoAuditoria(): string
    {
        return "Setor do protocolo {$this->sigla}";
    }
}
