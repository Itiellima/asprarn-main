<?php

namespace App\Models\Whatsapp;

use App\Models\Associado;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversa extends Model
{
    protected $table = 'wpp_conversas';

    protected $guarded = ['id'];

    protected $casts = ['assumida_em' => 'datetime', 'encerrada_em' => 'datetime', 'ultima_mensagem_em' => 'datetime', 'ultima_leitura_em' => 'datetime'];

    public const STATUS = [
        'robo' => ['Com o robô (escolhendo o setor)', 'secondary'],
        'fila' => ['Na fila', 'warning'],
        'atendimento' => ['Em atendimento', 'success'],
        'encerrada' => ['Encerrado', 'dark'],
    ];

    public function canal(): BelongsTo
    {
        return $this->belongsTo(Canal::class, 'canal_id');
    }

    public function fila(): BelongsTo
    {
        return $this->belongsTo(Fila::class, 'fila_id');
    }

    public function atendente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'atendente_id');
    }

    public function associado(): BelongsTo
    {
        return $this->belongsTo(Associado::class)->withoutGlobalScope('regional');
    }

    public function mensagens(): HasMany
    {
        return $this->hasMany(Mensagem::class, 'conversa_id')->orderBy('id');
    }

    public function aberta(): bool
    {
        return $this->status !== 'encerrada';
    }

    public function statusDescricao(): string
    {
        return self::STATUS[$this->status][0] ?? $this->status;
    }

    public function statusCor(): string
    {
        return self::STATUS[$this->status][1] ?? 'secondary';
    }

    public function naoLidas(): int
    {
        return $this->mensagens()->where('direcao', 'entrada')
            ->when($this->ultima_leitura_em, fn ($q) => $q->where('created_at', '>', $this->ultima_leitura_em))->count();
    }

    public function telefoneFormatado(): string
    {
        if ($this->origem === 'site') {
            $cpf = $this->cpf_contato ? preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $this->cpf_contato) : null;

            return 'Chat do site' . ($this->user_id ? ' · logado no sistema' : '') . ($cpf ? ' · CPF ' . $cpf : '') . ($this->email_contato ? ' · ' . $this->email_contato : '') . ($this->telefone !== 'site' ? ' · ' . $this->telefone : '');
        }
        $t = preg_replace('/\D/', '', $this->telefone);
        if (strlen($t) === 13 && str_starts_with($t, '55')) {
            return '(' . substr($t, 2, 2) . ') ' . substr($t, 4, 5) . '-' . substr($t, 9);
        }

        return $t;
    }

    /** Caso do Jurídico aberto a partir desta conversa */
    public function caso()
    {
        return $this->belongsTo(\App\Models\Juridico\Caso::class, 'caso_id');
    }
}
