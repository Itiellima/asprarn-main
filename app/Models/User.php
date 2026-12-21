<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Http;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Jetstream\HasProfilePhoto;
use Laravel\Sanctum\HasApiTokens;
use App\Models\Concerns\Auditavel;
use Spatie\Permission\Traits\HasRoles;

/**
 * @method bool hasRole(string|array $roles)
 */
class User extends Authenticatable
{
    use HasApiTokens;
    use Auditavel;
    use HasRoles;

    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory;
    use HasProfilePhoto;
    use Notifiable;
    use TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'associado_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array<int, string>
     */
    protected $appends = [
        'profile_photo_url',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'trocar_senha' => 'boolean',
        ];
    }

    public function associado()
    {
        return $this->belongsTo(Associado::class);
    }

    public function regional()
    {
        return $this->belongsTo(Regional::class);
    }

    /** Admin e presidente enxergam todas as regionais, mesmo se tiverem uma regional no cadastro */
    public function veTodasRegionais(): bool
    {
        return $this->regional_id === null || $this->hasAnyRole(['admin', 'presidente']);
    }

    /** Id da regional a que o usuário está restrito, ou null se enxerga todas */
    public function regionalRestrita(): ?int
    {
        return $this->veTodasRegionais() ? null : (int) $this->regional_id;
    }

    public function descricaoAuditoria(): string
    {
        return "{$this->name} ({$this->email})";
    }

    /**
     * Indica se a senha informada é o CPF do associado (a senha padrão),
     * com ou sem pontuação.
     */
    public function senhaEhCpf(?string $senha): bool
    {
        $cpf = preg_replace('/\D/', '', (string) $this->associado?->cpf);

        if ($cpf === '' || $senha === null) {
            return false;
        }

        return preg_replace('/[.\-\s]/', '', $senha) === $cpf;
    }

    public function posts()
    {
        return $this->hasMany(Post::class);
    }

    public function sendPasswordResetNotification($token): void
    {
        $url = url(route('password.reset', [
            'token' => $token,
            'email' => $this->email,
        ], false));

        Http::withHeaders([
            'x-api-key' => config('services.n8n.token'),
        ])->post('https://n8n.asprarn.com.br/webhook/e7d3cda2-bc0f-4b21-a46d-def676506122', [
                'email'     => $this->email,
                'nome'      => 'Recuperação de Senha',
                'usuario'   => $this->name,
                'url'       => $url,
                'evento'    => 'reset_password',
                
            ]);
    }
}
