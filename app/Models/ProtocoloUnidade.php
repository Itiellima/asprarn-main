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

    protected $casts = ['ativa' => 'boolean', 'recebe_do_associado' => 'boolean', 'cargos' => 'array'];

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
