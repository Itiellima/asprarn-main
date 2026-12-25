<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Chave pessoal do conector (Claude ou outra IA com MCP). Só o hash fica no banco. */
class IaConectorToken extends Model
{
    protected $table = 'ia_conector_tokens';

    protected $guarded = ['id'];

    protected $casts = ['ultimo_uso_em' => 'datetime', 'expira_em' => 'datetime', 'revogado_em' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Cria a chave e devolve [registro, chave em texto] — a chave em texto só aparece nesta hora */
    public static function gerar(User $user, string $nome, int $dias): array
    {
        $chave = 'aspra_' . Str::random(48);
        $registro = static::create([
            'user_id' => $user->id, 'nome' => mb_substr(trim($nome) ?: 'Claude', 0, 80),
            'token_hash' => hash('sha256', $chave), 'final' => substr($chave, -6),
            'expira_em' => $dias > 0 ? now()->addDays($dias) : null,
        ]);

        return [$registro, $chave];
    }

    public static function acharValida(?string $chave): ?self
    {
        if (!$chave || !str_starts_with($chave, 'aspra_')) {
            return null;
        }
        $t = static::where('token_hash', hash('sha256', $chave))->whereNull('revogado_em')->first();

        return $t && (!$t->expira_em || $t->expira_em->isFuture()) ? $t : null;
    }

    public function valida(): bool
    {
        return !$this->revogado_em && (!$this->expira_em || $this->expira_em->isFuture());
    }
}
