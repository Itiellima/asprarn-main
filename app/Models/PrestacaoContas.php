<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

/**
 * Prestação de contas de um mês ao Conselho Fiscal.
 * As regras ficam em App\Services\Financeiro\PrestacaoContasService.
 */
class PrestacaoContas extends Model
{
    use Auditavel;

    public const RASCUNHO = 'rascunho';
    public const AGUARDANDO_COASSINATURA = 'aguardando_coassinatura';
    public const EM_ANALISE = 'em_analise';
    public const APROVADA = 'aprovada';
    public const APROVADA_RESSALVAS = 'aprovada_ressalvas';
    public const REPROVADA = 'reprovada';

    public const STATUS = [
        self::RASCUNHO => ['Em preparação (tesouraria)', 'secondary'],
        self::AGUARDANDO_COASSINATURA => ['Aguardando a 2ª assinatura (Presidente e Diretor Financeiro)', 'primary'],
        self::EM_ANALISE => ['Em análise pelo Conselho Fiscal', 'warning'],
        self::APROVADA => ['Aprovada', 'success'],
        self::APROVADA_RESSALVAS => ['Aprovada com ressalvas', 'info'],
        self::REPROVADA => ['Reprovada', 'danger'],
    ];

    /** Meses nesses estados ficam travados no financeiro */
    /** O que o Conselho Fiscal enxerga: só o que já foi concluído e remetido pela Diretoria (nada em preparação) */
    public const VISIVEIS_AO_CONSELHO = [self::EM_ANALISE, self::APROVADA, self::APROVADA_RESSALVAS, self::REPROVADA];

    public const TRAVADAS = [self::AGUARDANDO_COASSINATURA, self::EM_ANALISE, self::APROVADA, self::APROVADA_RESSALVAS];

    public const VOTOS = [
        'aprovo' => 'Aprovo as contas',
        'aprovo_ressalvas' => 'Aprovo com ressalvas',
        'reprovo' => 'Reprovo as contas',
    ];

    /**
     * Estatuto, art. 34, "q": o Presidente Executivo apresenta o balancete mensal ao Conselho Fiscal
     * juntamente com o Diretor Financeiro – as duas assinaturas, de pessoas diferentes.
     */
    public const ASSINATURAS_ENVIO = [
        'tesoureiro' => ['perfil' => 'financeiro', 'nome' => 'Diretor Financeiro (tesoureiro)'],
        'presidente' => ['perfil' => 'presidente', 'nome' => 'Presidente Executivo'],
    ];

    public function aguardandoCoassinatura(): bool
    {
        return $this->status === self::AGUARDANDO_COASSINATURA;
    }

    /** Papéis do envio que ainda faltam assinar */
    public function assinaturasEnvioPendentes(): array
    {
        $feitas = $this->assinaturasValidas()->whereIn('papel', array_keys(self::ASSINATURAS_ENVIO))->pluck('papel')->all();

        return array_values(array_diff(array_keys(self::ASSINATURAS_ENVIO), $feitas));
    }

    /** Estatuto, art. 41, §1º: 4 membros efetivos. §5º: parecer ratificado pela maioria deles (3). */
    public const MEMBROS_EFETIVOS = 4;
    public const MAIORIA_EFETIVOS = 3;

    /** Estatuto, art. 42, "b": parecer em até 10 dias; "c": pelo menos 15 dias para regularizar */
    public const PRAZO_PARECER_DIAS = 10;
    public const PRAZO_REGULARIZACAO_DIAS = 15;

    protected $table = 'prestacoes_contas';

    protected $attributes = ['status' => self::RASCUNHO];

    protected $fillable = [
        'competencia', 'resumo', 'hash_resumo', 'saldo_inicial', 'receitas', 'despesas', 'saldo_final',
        'nota_tesouraria', 'preparado_por',
    ];

    protected $casts = [
        'competencia' => 'date',
        'resumo' => 'array',
        'saldo_inicial' => 'decimal:2',
        'receitas' => 'decimal:2',
        'despesas' => 'decimal:2',
        'saldo_final' => 'decimal:2',
        'enviado_em' => 'datetime',
        'concluido_em' => 'datetime',
        'prazo_parecer' => 'date',
        'prazo_regularizacao' => 'date',
    ];

    public function assinaturas()
    {
        return $this->hasMany(PrestacaoAssinatura::class, 'prestacao_id')->orderBy('assinado_em');
    }

    public function assinaturasValidas()
    {
        return $this->assinaturas()->whereNull('invalidada_em');
    }

    public function esclarecimentos()
    {
        return $this->hasMany(PrestacaoEsclarecimento::class, 'prestacao_id')->orderBy('created_at');
    }

    public function ajustes()
    {
        return $this->hasMany(PrestacaoAjuste::class, 'prestacao_id')->orderBy('liberado_em');
    }

    public function ajusteAberto(): ?PrestacaoAjuste
    {
        return $this->ajustes()->whereNull('encerrado_em')->latest('liberado_em')->first();
    }

    public function preparador()
    {
        return $this->belongsTo(User::class, 'preparado_por');
    }

    public function enviador()
    {
        return $this->belongsTo(User::class, 'enviado_por');
    }

    public function rascunho(): bool
    {
        return $this->status === self::RASCUNHO;
    }

    public function emAnalise(): bool
    {
        return $this->status === self::EM_ANALISE;
    }

    public function concluida(): bool
    {
        return in_array($this->status, [self::APROVADA, self::APROVADA_RESSALVAS, self::REPROVADA], true);
    }

    public function aprovada(): bool
    {
        return in_array($this->status, [self::APROVADA, self::APROVADA_RESSALVAS], true);
    }

    public function competenciaDescricao(): string
    {
        $meses = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

        return $meses[(int) $this->competencia->format('n')] . '/' . $this->competencia->format('Y');
    }

    public function statusDescricao(): string
    {
        return self::STATUS[$this->status][0] ?? $this->status;
    }

    public function statusCor(): string
    {
        return self::STATUS[$this->status][1] ?? 'secondary';
    }

    /** Código curto para conferir o documento impresso */
    public function codigoVerificacao(): string
    {
        return strtoupper(substr($this->hash_resumo, 0, 4) . '-' . substr($this->hash_resumo, 4, 4) . '-' . substr($this->hash_resumo, 8, 4));
    }

    public function descricaoAuditoria(): string
    {
        return 'Prestação de contas de ' . $this->competenciaDescricao();
    }
}
