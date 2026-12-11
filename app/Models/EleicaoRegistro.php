<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Registro de ações administrativas de uma eleição (auditoria). Só é gravado, nunca editado. */
class EleicaoRegistro extends Model
{
    protected $table = 'eleicao_registros';

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'acao', 'detalhes'];

    public const ACOES = [
        'criacao' => 'Criação',
        'edicao' => 'Edição',
        'candidato_incluido' => 'Candidato incluído',
        'candidato_removido' => 'Candidato removido',
        'abertura' => 'Abertura (zerésima)',
        'apuracao' => 'Apuração',
        'divergencia' => 'Divergência',
        'cancelamento' => 'Cancelamento',
        'anulacao' => 'Anulação',
    ];

    public function acaoDescricao(): string
    {
        return self::ACOES[$this->acao] ?? $this->acao;
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
