<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Tipo de documento do Protocolo (Ofício, Edital, Comprovante...), cadastrável em Protocolo → Configurar */
class ProtocoloTipoDocumento extends Model
{
    protected $table = 'protocolo_tipos_documento';

    protected $fillable = ['chave', 'nome', 'grupo', 'modelo', 'publicavel', 'ativo', 'ordem'];

    protected $casts = ['publicavel' => 'boolean', 'ativo' => 'boolean'];

    public const GRUPOS = ['interno' => 'Escrito no sistema', 'externo' => 'Arquivo juntado (PDF ou imagem)'];

    public static function internos(bool $soAtivos = true): Collection
    {
        return static::where('grupo', 'interno')->when($soAtivos, fn ($q) => $q->where('ativo', true))->orderBy('ordem')->orderBy('nome')->get();
    }

    public static function externos(bool $soAtivos = true): Collection
    {
        return static::where('grupo', 'externo')->when($soAtivos, fn ($q) => $q->where('ativo', true))->orderBy('ordem')->orderBy('nome')->get();
    }

    /** Nome do tipo pela chave (com cache por requisição) */
    public static function nomeDe(?string $chave): ?string
    {
        // once(): uma consulta por requisição (o Laravel limpa entre requisições e entre testes)
        $mapa = once(fn () => static::pluck('nome', 'chave')->all());

        return $mapa[$chave] ?? null;
    }

    /** Modelo com os campos do processo preenchidos */
    public function modeloPreenchido(ProtocoloProcesso $p, ?ProtocoloUnidade $unidade, ?User $user): string
    {
        $meses = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
        $hoje = now();

        return strtr((string) $this->modelo, [
            '[NUMERO_PROCESSO]' => e($p->numero),
            '[INTERESSADO]' => e($p->nomeInteressado() ?? '—'),
            '[ASSUNTO]' => e($p->assunto),
            '[SETOR]' => e($unidade?->nome ?? ''),
            '[USUARIO]' => e($user?->name ?? ''),
            '[ANO]' => $hoje->format('Y'),
            '[DATA]' => $hoje->format('d/m/Y'),
            '[DATA_EXTENSO]' => $hoje->day . ' de ' . $meses[$hoje->month] . ' de ' . $hoje->year,
        ]);
    }
}
