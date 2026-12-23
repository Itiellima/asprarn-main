<?php

namespace App\Models\Juridico;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Modelo extends Model
{
    use Auditavel;

    protected $table = 'jur_modelos';

    protected $guarded = ['id'];

    protected $casts = ['campos' => 'array', 'ativo' => 'boolean'];

    public const CATEGORIAS = [
        'peticao_inicial' => 'Petição inicial',
        'cumprimento_sentenca' => 'Cumprimento de sentença / execução',
        'manifestacao' => 'Manifestação / réplica',
        'recurso' => 'Recurso',
        'defesa_administrativa' => 'Defesa administrativa / disciplinar',
        'requerimento_administrativo' => 'Requerimento administrativo',
        'parecer' => 'Parecer',
        'procuracao' => 'Procuração',
        'contrato' => 'Contrato / termo',
        'declaracao' => 'Declaração',
        'outro' => 'Outro',
    ];

    public function tipo(): BelongsTo
    {
        return $this->belongsTo(TipoCaso::class, 'tipo_id');
    }

    public function categoriaDescricao(): string
    {
        return self::CATEGORIAS[$this->categoria] ?? $this->categoria;
    }

    public function descricaoAuditoria(): string
    {
        return "Modelo de peça {$this->nome} (v{$this->versao})";
    }
}
