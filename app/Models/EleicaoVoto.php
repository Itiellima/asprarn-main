<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Um voto na urna: só a eleição e o candidato. Sem associado, sem usuário e sem horário.
 */
class EleicaoVoto extends Model
{
    use HasUuids;

    protected $table = 'eleicao_votos';

    public $timestamps = false;

    protected $fillable = ['candidato_id'];

    /**
     * UUID v4 (totalmente aleatório). O padrão do Laravel é um UUID ordenado pelo tempo,
     * que revelaria a ordem dos votos e permitiria casar com a ordem de votou_em.
     */
    public function newUniqueId(): string
    {
        return (string) Str::uuid();
    }

    public function candidato()
    {
        return $this->belongsTo(EleicaoCandidato::class, 'candidato_id');
    }
}
