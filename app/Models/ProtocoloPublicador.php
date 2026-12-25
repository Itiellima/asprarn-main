<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Quem, além da Presidência, publica para os associados: um cargo da Diretoria (segue o mandato) ou uma pessoa, em todos ou alguns tipos */
class ProtocoloPublicador extends Model
{
    protected $table = 'protocolo_publicadores';

    protected $guarded = ['id'];

    protected $casts = ['tipos' => 'array', 'ativo' => 'boolean'];

    public function funcao()
    {
        return $this->belongsTo(DiretoriaFuncao::class, 'diretoria_funcao_id');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function descricaoTipos(): string
    {
        return empty($this->tipos) ? 'qualquer tipo de documento'
            : collect($this->tipos)->map(fn ($c) => ProtocoloTipoDocumento::nomeDe($c) ?? $c)->join(', ');
    }
}
