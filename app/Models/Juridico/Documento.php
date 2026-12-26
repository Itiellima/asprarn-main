<?php

namespace App\Models\Juridico;

use App\Models\Concerns\Auditavel;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Documento extends Model
{
    use Auditavel;

    protected $table = 'jur_documentos';

    protected $guarded = ['id'];

    protected $casts = [
        'enviado_pelo_associado' => 'boolean',
        'visivel_associado' => 'boolean',
        'incluir_protocolo' => 'boolean',
    ];

    protected $attributes = ['status' => 'ativo'];

    public const CATEGORIAS = [
        'documento_pessoal' => 'Documento pessoal',
        'comprovante' => 'Comprovante',
        'contracheque' => 'Contracheque / ficha financeira',
        'ficha_funcional' => 'Ficha funcional / avaliação',
        'procuracao' => 'Procuração',
        'contrato' => 'Contrato / termo',
        'peca' => 'Peça (petição, defesa, recurso, parecer)',
        'decisao' => 'Decisão / despacho / sentença',
        'notificacao' => 'Notificação / intimação / portaria',
        'prova' => 'Prova (fotos, áudios, declarações)',
        'outro' => 'Outro',
    ];

    public function caso(): BelongsTo
    {
        return $this->belongsTo(Caso::class, 'caso_id');
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enviado_por');
    }

    public function assinaturas(): HasMany
    {
        return $this->hasMany(Assinatura::class, 'documento_id')->orderBy('assinado_em');
    }

    public function ehPeca(): bool
    {
        return in_array($this->status, ['rascunho', 'assinado'], true) || $this->categoria === 'peca';
    }

    public function categoriaDescricao(): string
    {
        return self::CATEGORIAS[$this->categoria] ?? $this->categoria;
    }

    public function ehPdf(): bool
    {
        return $this->mime === 'application/pdf';
    }

    public function tamanhoLegivel(): string
    {
        $kb = $this->tamanho / 1024;

        return $kb > 1024 ? number_format($kb / 1024, 1, ',', '.') . ' MB' : number_format(max(1, ceil($kb)), 0, ',', '.') . ' KB';
    }

    public function descricaoAuditoria(): string
    {
        return "Documento \"{$this->titulo}\" do caso " . ($this->caso?->numero ?? $this->caso_id);
    }
}
