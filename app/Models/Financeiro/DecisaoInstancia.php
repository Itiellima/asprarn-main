<?php

namespace App\Models\Financeiro;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Decisão sobre as contas tomada acima do Conselho Fiscal, com a ata:
 * Conselho Deliberativo (quando o Conselho Fiscal não aprova ou falta) ou Assembleia Geral (instância máxima).
 */
class DecisaoInstancia extends Model
{
    protected $table = 'prestacao_decisoes_instancia';

    /** Ordem de força: vale a decisão da instância mais alta */
    public const INSTANCIAS = [
        'conselho_deliberativo' => ['Conselho Deliberativo', 2],
        'assembleia_geral' => ['Assembleia Geral', 3],
    ];

    public const TIPOS = ['periodo' => 'Mês ou período', 'anual' => 'Contas do ano', 'mandato' => 'Contas do mandato'];

    public const RESULTADOS = [
        'aprovada' => ['Aprovada', 'success'],
        'aprovada_ressalvas' => ['Aprovada com ressalvas', 'warning'],
        'reprovada' => ['Reprovada', 'danger'],
    ];

    protected $fillable = ['instancia', 'tipo', 'descricao', 'inicio', 'fim', 'data_decisao', 'resultado', 'observacao', 'ata_caminho', 'registrado_por'];

    protected $casts = ['inicio' => 'date', 'fim' => 'date', 'data_decisao' => 'date'];

    public function autor()
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }

    public function instanciaNome(): string
    {
        return self::INSTANCIAS[$this->instancia][0] ?? $this->instancia;
    }

    public function forca(): int
    {
        return self::INSTANCIAS[$this->instancia][1] ?? 0;
    }

    public function aprovou(): bool
    {
        return in_array($this->resultado, ['aprovada', 'aprovada_ressalvas'], true);
    }

    public function resultadoDescricao(): string
    {
        return (self::RESULTADOS[$this->resultado][0] ?? $this->resultado) . ($this->instancia === 'assembleia_geral' ? ' pela Assembleia Geral' : ' pelo Conselho Deliberativo');
    }

    public function selo(): string
    {
        return $this->resultadoDescricao() . ' em ' . $this->data_decisao->format('d/m/Y');
    }

    public function resultadoCor(): string
    {
        return self::RESULTADOS[$this->resultado][1] ?? 'secondary';
    }

    public function cobre(\Carbon\CarbonInterface $mes): bool
    {
        return $mes->copy()->startOfMonth()->betweenIncluded($this->inicio->copy()->startOfMonth(), $this->fim->copy()->startOfMonth());
    }

    public function periodoDescricao(): string
    {
        return $this->inicio->isSameMonth($this->fim) ? $this->inicio->format('m/Y') : $this->inicio->format('m/Y') . ' a ' . $this->fim->format('m/Y');
    }
}
