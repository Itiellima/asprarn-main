<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EleicaoCandidato extends Model
{
    protected $table = 'eleicao_candidatos';

    protected $fillable = ['nome'];

    public function eleicao()
    {
        return $this->belongsTo(Eleicao::class);
    }

    // Foto no bucket de mídia, no mesmo padrão de posts e banners (App\Models\File)
    public function foto()
    {
        return $this->morphOne(File::class, 'fileable');
    }

    protected static function booted()
    {
        // Apaga o registro da foto; o File apaga o arquivo do bucket depois do commit
        static::deleting(function (EleicaoCandidato $candidato) {
            $candidato->foto?->delete();
        });
    }
}
