<?php

namespace App\Models\Reuniao;

use App\Models\Juridico\Caso;
use App\Models\ProtocoloUnidade;
use App\Models\Regional;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Reunião por vídeo fechada, só com os convidados (Diretoria, setor/regional, convênio, Jurídico) */
class Reuniao extends Model
{
    use \App\Models\Concerns\TemGravacoes;

    protected $table = 'reunioes';

    protected $guarded = ['id'];

    protected $casts = [
        'inicio_previsto' => 'datetime', 'aberta_em' => 'datetime', 'encerrada_em' => 'datetime', 'relatorio_em' => 'datetime',
        'gravacao_permitida' => 'boolean',
    ];

    public const TIPOS = [
        'diretoria' => 'Diretoria / Conselhos',
        'setor' => 'Setor / Regional (administrativa)',
        'convenio' => 'Convênio',
        'juridico' => 'Jurídico (ligada a um caso)',
        'saude' => 'Atendimento com profissional conveniado',
    ];

    public const STATUS = [
        'agendada' => ['Agendada', 'secondary'], 'aberta' => ['Acontecendo agora', 'danger'],
        'encerrada' => ['Encerrada', 'dark'], 'cancelada' => ['Cancelada', 'light'],
    ];

    /** Reunião dentro do sistema: vídeo direto entre os navegadores funciona bem até este número de pessoas */
    public const LIMITE_SISTEMA = 6;

    public const LIMITE_AMPLA = 20;

    public function getRouteKeyName(): string
    {
        return 'id';
    }

    public function participantes()
    {
        return $this->hasMany(Participante::class, 'reuniao_id');
    }

    public function votacoes()
    {
        return $this->hasMany(Votacao::class, 'reuniao_id');
    }

    public function unidade()
    {
        return $this->belongsTo(ProtocoloUnidade::class, 'unidade_id');
    }

    public function regional()
    {
        return $this->belongsTo(Regional::class, 'regional_id');
    }

    public function caso()
    {
        return $this->belongsTo(Caso::class, 'caso_id');
    }

    public function criador()
    {
        return $this->belongsTo(User::class, 'criada_por');
    }

    public function limite(): int
    {
        return $this->modo === 'ampla' ? self::LIMITE_AMPLA : self::LIMITE_SISTEMA;
    }

    public function sigilosa(): bool
    {
        return in_array($this->tipo, ['juridico', 'saude'], true);
    }

    /** Atendimento com profissional conveniado: só o profissional e o atendido; a ASPRA não vê nomes nem conteúdo */
    public function privada(): bool
    {
        return $this->tipo === 'saude';
    }

    public function empresa()
    {
        return $this->belongsTo(\App\Models\Empresa::class, 'empresa_id');
    }

    public function encerrada(): bool
    {
        return in_array($this->status, ['encerrada', 'cancelada'], true);
    }

    /** Endereço da videochamada na reunião ampla: servidor próprio da ASPRA, se configurado; senão o link externo */
    public function linkVideochamada(): ?string
    {
        $servidor = rtrim((string) config('services.video.servidor_reunioes'), '/');
        if ($this->modo === 'ampla' && $servidor !== '') {
            return $servidor . '/aspra-' . $this->codigo;
        }

        return $this->modo === 'ampla' ? $this->link_externo : null;
    }

    public function descricaoAuditoria(): string
    {
        if ($this->privada()) {
            return 'Atendimento por vídeo com profissional conveniado';
        }

        return ($this->sigilosa() ? 'Reunião do Jurídico' : $this->titulo) . ' (' . (self::TIPOS[$this->tipo] ?? $this->tipo) . ')';
    }
}
