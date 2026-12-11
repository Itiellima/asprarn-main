<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Eleição oficial com voto secreto. As regras (abrir, votar, apurar) ficam em
 * App\Services\EleicaoService; aqui só os dados e as consultas.
 *
 * Ciclo: rascunho (editável) -> aberta (lista de eleitores congelada, recebe votos
 * entre inicio e fim) -> apurada (resultado congelado, com código de verificação).
 *
 * Cancelada: a partir de aberta ou apurada. Nada é apagado. Cancelada antes da apuração,
 * os votos nunca são contados; cancelada depois (anulada), o resultado fica, marcado como anulado.
 */
class Eleicao extends Model
{
    public const RASCUNHO = 'rascunho';
    public const ABERTA = 'aberta';
    public const APURADA = 'apurada';
    public const CANCELADA = 'cancelada';

    protected $table = 'eleicoes';

    protected $fillable = ['titulo', 'cargo', 'descricao', 'inicio', 'fim'];

    protected $casts = [
        'inicio' => 'datetime',
        'fim' => 'datetime',
        'aberta_em' => 'datetime',
        'apurada_em' => 'datetime',
        'cancelada_em' => 'datetime',
        'resultado' => 'array',
    ];

    public function situacoes()
    {
        return $this->belongsToMany(Situacao::class, 'eleicao_situacao');
    }

    public function candidatos()
    {
        return $this->hasMany(EleicaoCandidato::class)->orderBy('nome');
    }

    public function eleitores()
    {
        return $this->hasMany(EleicaoEleitor::class)->orderBy('nome');
    }

    public function votos()
    {
        return $this->hasMany(EleicaoVoto::class);
    }

    public function registros()
    {
        return $this->hasMany(EleicaoRegistro::class)->orderBy('created_at')->orderBy('id');
    }

    public function criador()
    {
        return $this->belongsTo(User::class, 'criada_por');
    }

    public function canceladaPor()
    {
        return $this->belongsTo(User::class, 'cancelada_por');
    }

    /** Eleições em que o associado está na lista de eleitores */
    public function scopeDoEleitor(Builder $query, int $associadoId): Builder
    {
        return $query->whereHas('eleitores', fn ($q) => $q->where('associado_id', $associadoId));
    }

    public function emRascunho(): bool
    {
        return $this->status === self::RASCUNHO;
    }

    public function apurada(): bool
    {
        return $this->status === self::APURADA;
    }

    public function cancelada(): bool
    {
        return $this->status === self::CANCELADA;
    }

    /** Cancelada depois da apuração: o resultado existe, mas não vale */
    public function anulada(): bool
    {
        return $this->cancelada() && $this->apurada_em !== null;
    }

    /** Tem resultado para mostrar (apurada, ou anulada depois de apurada) */
    public function temResultado(): bool
    {
        return $this->apurada_em !== null && $this->resultado !== null;
    }

    /** Só aberta ou apurada pode ser cancelada; rascunho se exclui */
    public function podeCancelar(): bool
    {
        return in_array($this->status, [self::ABERTA, self::APURADA], true);
    }

    /** Recebendo votos agora: aberta e dentro do prazo (horário do servidor) */
    public function recebendoVotos(): bool
    {
        return $this->status === self::ABERTA && now()->between($this->inicio, $this->fim);
    }

    /** Aberta, mas o prazo já acabou: pronta para apurar */
    public function aguardandoApuracao(): bool
    {
        return $this->status === self::ABERTA && now()->greaterThan($this->fim);
    }

    public function situacaoDescricao(): string
    {
        return match (true) {
            $this->emRascunho() => 'Rascunho',
            $this->apurada() => 'Apurada',
            $this->anulada() => 'Anulada',
            $this->cancelada() => 'Cancelada',
            $this->recebendoVotos() => 'Votação aberta',
            $this->aguardandoApuracao() => 'Votação encerrada, aguardando apuração',
            default => 'Aberta, votação começa em ' . $this->inicio->format('d/m/Y \à\s H:i'),
        };
    }
}
