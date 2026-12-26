<?php

namespace App\Models\Juridico;

use App\Models\Associado;
use App\Models\Concerns\Auditavel;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Caso extends Model
{
    use Auditavel;

    protected $table = 'jur_casos';

    protected $guarded = ['id'];

    protected $casts = ['sigiloso' => 'boolean', 'encerrado_em' => 'datetime', 'ultima_movimentacao_em' => 'datetime', 'datajud_atualizado_em' => 'datetime'];

    public const INSTANCIAS = ['Administrativo', '1º grau', 'Juizado Especial', 'Turma Recursal', '2º grau', 'STJ', 'STF', 'TST', 'Tribunal Superior'];

    protected $attributes = ['etapa' => 'triagem'];

    /** Caminho do caso, do pedido ao encerramento */
    public const ETAPAS = [
        'triagem' => ['Triagem', 'secondary', 'bi-ui-checks'],
        'contrato' => ['Contrato e procuração', 'info', 'bi-file-earmark-text'],
        'documentos' => ['Documentos', 'primary', 'bi-folder2-open'],
        'peca' => ['Peça', 'warning', 'bi-pen'],
        'protocolo' => ['Protocolo', 'dark', 'bi-send'],
        'acompanhamento' => ['Acompanhamento', 'success', 'bi-eye'],
        'encerrado' => ['Encerrado', 'secondary', 'bi-archive'],
    ];

    public const RESULTADOS = [
        'procedente' => 'Procedente / ganho',
        'parcialmente_procedente' => 'Parcialmente procedente',
        'improcedente' => 'Improcedente / perdido',
        'acordo' => 'Acordo',
        'exito_administrativo' => 'Êxito na via administrativa',
        'sem_exito_administrativo' => 'Sem êxito na via administrativa',
        'parecer_emitido' => 'Parecer ou orientação dada',
        'desistencia' => 'Desistência do associado',
        'extinto' => 'Extinto sem julgamento do mérito',
        'arquivado' => 'Arquivado',
    ];

    public const PAPEIS_ASSOCIADO = ['assistido' => 'Assistido', 'autor' => 'Autor', 'substituido' => 'Substituído (ação coletiva)', 'interessado' => 'Interessado'];

    public function tipo(): BelongsTo
    {
        return $this->belongsTo(TipoCaso::class, 'tipo_id');
    }

    public function casoPai(): BelongsTo
    {
        return $this->belongsTo(self::class, 'caso_pai_id');
    }

    public function execucoes(): HasMany
    {
        return $this->hasMany(self::class, 'caso_pai_id');
    }

    public function associados(): BelongsToMany
    {
        // Quem vê o caso vê os associados dele, de qualquer regional (o acesso é decidido pelo caso)
        return $this->belongsToMany(Associado::class, 'jur_caso_associado', 'caso_id', 'associado_id')->withPivot('papel')
            ->withoutGlobalScope('regional');
    }

    public function responsaveis(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'jur_caso_responsaveis', 'caso_id', 'user_id')->withPivot('papel');
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(Documento::class, 'caso_id');
    }

    public function triagens(): HasMany
    {
        return $this->hasMany(Triagem::class, 'caso_id')->latest();
    }

    public function movimentos(): HasMany
    {
        return $this->hasMany(Movimento::class, 'caso_id')->orderByDesc('data_hora');
    }

    public function andamentos(): HasMany
    {
        return $this->hasMany(Andamento::class, 'caso_id')->orderByDesc('created_at')->orderByDesc('id');
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aberto_por');
    }

    public function etapaDescricao(): string
    {
        return self::ETAPAS[$this->etapa][0] ?? $this->etapa;
    }

    public function etapaCor(): string
    {
        return self::ETAPAS[$this->etapa][1] ?? 'secondary';
    }

    public function categoriaDescricao(): string
    {
        return TipoCaso::CATEGORIAS[$this->categoria] ?? $this->categoria;
    }

    public function resultadoDescricao(): ?string
    {
        return $this->resultado ? (self::RESULTADOS[$this->resultado] ?? $this->resultado) : null;
    }

    public function encerrado(): bool
    {
        return $this->etapa === 'encerrado';
    }

    /** Associado principal (o primeiro), para as peças individuais */
    public function associadoPrincipal(): ?Associado
    {
        return $this->associados->first();
    }

    public function descricaoAuditoria(): string
    {
        return "Caso {$this->numero}";
    }
}
