<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Declaração ou documento que o associado pode pedir pela Minha Página (configurável) */
class DocumentoAssociadoTipo extends Model
{
    protected $table = 'documentos_associado_tipos';

    protected $guarded = ['id'];

    protected $casts = ['disponivel' => 'boolean', 'exige_autorizacao' => 'boolean'];

    public function funcao()
    {
        return $this->belongsTo(DiretoriaFuncao::class, 'diretoria_funcao_id');
    }

    public function responsavel()
    {
        return $this->belongsTo(User::class, 'responsavel_user_id');
    }

    public function quemAutoriza(): string
    {
        $extra = $this->funcao?->nome ?? $this->responsavel?->name;

        return 'Presidência' . ($extra ? " ou {$extra}" : '');
    }
}
