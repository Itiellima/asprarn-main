<?php

namespace App\Models\Reuniao;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Votacao extends Model
{
    protected $table = 'reuniao_votacoes';

    protected $guarded = ['id'];

    protected $casts = ['opcoes' => 'array', 'aberta_em' => 'datetime', 'encerrada_em' => 'datetime'];

    public const MODOS = ['nominal' => 'Nominal (registra o voto de cada um)', 'secreto' => 'Secreta (registra só quem votou)'];

    public function reuniao()
    {
        return $this->belongsTo(Reuniao::class, 'reuniao_id');
    }

    public function votos()
    {
        return $this->hasMany(Voto::class, 'votacao_id');
    }

    public function resultado(): array
    {
        $contagem = array_fill_keys($this->opcoes ?? [], 0);
        $linhas = $this->modo === 'secreto'
            ? DB::table('reuniao_urna')->where('votacao_id', $this->id)->pluck('opcao')
            : $this->votos()->pluck('opcao');
        foreach ($linhas as $o) {
            $contagem[$o] = ($contagem[$o] ?? 0) + 1;
        }

        return $contagem;
    }
}
