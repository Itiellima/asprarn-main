<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

class DiretoriaMembro extends Model
{
    use Auditavel;

    protected $fillable = [
        'associado_id',
        'diretoria_id',
        'diretoria_funcoes_id',
        'inicio_mandato',
        'fim_mandato',
        'ativo'
    ];

    protected $casts = [
        'ativo' => 'boolean',
    ];


    public function associado()
    {
        return $this->belongsTo(Associado::class);
    }

    public function diretoria()
    {
        return $this->belongsTo(Diretoria::class);
    }

    public function funcao()
    {
        return $this->belongsTo(DiretoriaFuncao::class, 'diretoria_funcoes_id');
    }


    /** Níveis de acesso: mudou o cargo ou o mandato, os setores da pessoa acompanham */
    protected static function booted(): void
    {
        $sync = function (self $m) {
            $u = \App\Models\User::where('associado_id', $m->associado_id)->first();
            if ($u) {
                app(\App\Services\Protocolo\SetoresPorCargoService::class)->sincronizar($u);
            }
        };
        static::saved($sync);
        static::deleted($sync);
    }
}
