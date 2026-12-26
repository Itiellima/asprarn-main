<?php

namespace App\Models\Video;

use Illuminate\Database\Eloquent\Model;

/** Votação aberta durante uma assembleia ou reunião por vídeo */
class Votacao extends Model
{
    protected $table = 'transmissao_votacoes';

    protected $guarded = ['id'];

    protected $casts = ['opcoes' => 'array', 'aberta_em' => 'datetime', 'encerrada_em' => 'datetime'];

    public const MODOS = ['nominal' => 'Nominal (registra o voto de cada um)', 'secreto' => 'Secreta (registra só quem votou)'];

    public function transmissao()
    {
        return $this->belongsTo(Transmissao::class, 'transmissao_id');
    }

    public function votos()
    {
        return $this->hasMany(Voto::class, 'votacao_id');
    }

    /** Na secreta, a contagem só aparece depois de encerrada: a parcial mudando a cada voto mostraria a escolha de quem acabou de votar */
    public function resultadoVisivel(): bool
    {
        return $this->modo !== 'secreto' || $this->status === 'encerrada';
    }

    /** Contagem por opção (na secreta, pela urna) */
    public function resultado(): array
    {
        $contagem = array_fill_keys($this->opcoes ?? [], 0);
        $linhas = $this->modo === 'secreto'
            ? \Illuminate\Support\Facades\DB::table('transmissao_urna')->where('votacao_id', $this->id)->pluck('opcao')
            : $this->votos()->pluck('opcao');
        foreach ($linhas as $o) {
            $contagem[$o] = ($contagem[$o] ?? 0) + 1;
        }

        return $contagem;
    }
}
