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
        'oab',
        'oab_uf',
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
            'acesso_expira_em' => 'date',
            'cargo_em_outra_conta' => 'boolean',
        ];
    }

    /** O próprio cadastro: nunca passa pelo filtro por regional (o associado sempre vê os próprios dados) */
    public function associado()
    {
        return $this->belongsTo(Associado::class)->withoutGlobalScope('regional');
    }

    /** Cargos no Conselho Fiscal (Estatuto, arts. 41 e 44) */
    public const CARGOS_CONSELHO = [
        'presidente' => 'Presidente do Conselho (vota só no empate)',
        'secretario' => 'Secretário (membro efetivo)',
        'efetivo' => 'Membro efetivo',
        'suplente_convocado' => 'Suplente convocado (no lugar de efetivo)',
        'suplente' => 'Suplente (acompanha, não vota)',
    ];

    /** Vota a prestação de contas: efetivos e suplente convocado; o presidente do Conselho só no empate */
    public function votaNoConselho(): bool
    {
        return $this->hasRole('conselho_fiscal') && in_array($this->conselho_cargo, ['secretario', 'efetivo', 'suplente_convocado'], true);
    }

    public function presideConselho(): bool
    {
        return $this->hasRole('conselho_fiscal') && $this->conselho_cargo === 'presidente';
    }

    public function regional()
    {
        return $this->belongsTo(Regional::class);
    }

    /**
     * Perfis da equipe que ficam restritos à regional do cadastro. Conselho Fiscal não entra: é só da sede.
     * Associado e "user" não entram:
     * eles só consultam os próprios dados, e o filtro poderia esconder o próprio cadastro.
     */
    public const PERFIS_POR_REGIONAL = ['moderador', 'financeiro'];

    /**
     * Cargos da diretoria de uma regional (presidente em 24/12/2026). É só informação: o que a pessoa pode
     * fazer no sistema vem dos perfis. Regional não tem Conselho Fiscal: o CF é só da sede estadual.
     */
    public const CARGOS_REGIONAL = ['Presidente', 'Vice-presidente', 'Tesoureiro', 'Secretário'];

    /**
     * Enxerga todas as regionais: sem regional no cadastro, ligado à Sede (regional matriz),
     * admin e presidentes, ou quem não é da equipe restringível.
     */
    public function veTodasRegionais(): bool
    {
        return $this->regional_id === null
            || $this->hasAnyRole(['admin', 'presidente', 'presidente_deliberativo'])
            || !$this->hasAnyRole(self::PERFIS_POR_REGIONAL)
            || (bool) $this->regional?->matriz;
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

    /**
     * Quem autoriza sozinho as ações sensíveis (senha master): o Presidente Executivo e o
     * Presidente do Conselho Deliberativo, que tem autonomia (Estatuto, art. 14, §5º).
     */
    public const AUTORIZADORES = ['presidente', 'presidente_deliberativo'];

    public function autorizaSozinho(): bool
    {
        return $this->hasAnyRole(self::AUTORIZADORES);
    }

    /** Setores do Protocolo ASPRA a que o usuário pertence */
    public function unidadesProtocolo(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(ProtocoloUnidade::class, 'protocolo_unidade_user', 'user_id', 'unidade_id')->withPivot('por_cargo');
    }

    // ================================================================= Jurídico

    /**
     * Equipe do Jurídico ASPRA:
     * - advogado: conduz os casos e assina as peças;
     * - estagiario: trabalha nos casos, mas só assina junto com um advogado;
     * - secretaria_juridica: atendimento, triagem e documentos;
     * - coordenador_juridico: advogado(a) que coordena o setor (vê todos os casos, distribui e cuida da equipe);
     * - presidente / admin: gestão (veem também os casos sigilosos).
     */
    public const EQUIPE_JURIDICA = ['presidente', 'presidente_deliberativo', 'coordenador_juridico', 'advogado', 'estagiario', 'secretaria_juridica'];

    /** Perfis da equipe que o(a) Coordenador(a) Jurídico(a) pode dar e tirar */
    public const PERFIS_EQUIPE_JURIDICA = ['advogado' => 'Advogado(a)', 'estagiario' => 'Estagiário(a)', 'secretaria_juridica' => 'Secretaria jurídica'];

    /** Coordenador(a) Jurídico(a): só vale junto com o perfil de advogado (precisa da OAB) */
    public function coordenaJuridico(): bool
    {
        return $this->hasRole('coordenador_juridico') && $this->hasRole('advogado');
    }

    /** Gestão do setor Jurídico: as duas Presidências e o(a) Coordenador(a) Jurídico(a) */
    public function gestorDoSetorJuridico(): bool
    {
        return $this->gestorJuridico() || $this->coordenaJuridico();
    }

    public function ehEquipeJuridica(): bool
    {
        return $this->hasAnyRole(self::EQUIPE_JURIDICA);
    }

    public function ehAdvogado(): bool
    {
        return $this->hasRole('advogado');
    }

    public function ehEstagiario(): bool
    {
        return $this->hasRole('estagiario') && !$this->hasRole('advogado');
    }

    /** Gestão do jurídico: vê casos sigilosos e configura tipos de caso */
    /** Vê todos os casos (inclusive sigilosos): só as duas Presidências (níveis de acesso, 25/12/2026) */
    public function gestorJuridico(): bool
    {
        return $this->hasAnyRole(['presidente', 'presidente_deliberativo']);
    }

    /**
     * Votação ASPRA: quem conduz as votações (cria, monta a folha, emite a zerésima, apura).
     * O Estatuto dá a condução das eleições à Comissão Eleitoral; o presidente e o admin
     * também entram para as deliberações e consultas.
     */
    public const GESTAO_VOTACAO = ['presidente', 'admin', 'comissao_eleitoral'];

    public function gereVotacao(): bool
    {
        return $this->hasAnyRole(self::GESTAO_VOTACAO);
    }

    public function oabFormatada(): ?string
    {
        if (!$this->oab) {
            return null;
        }
        // 12345 -> 12.345 (como sai nas peças); números com letras (ex.: 1234-A) ficam como estão
        $num = ctype_digit((string) $this->oab) ? number_format((int) $this->oab, 0, ',', '.') : $this->oab;

        return 'OAB/' . ($this->oab_uf ?: 'RN') . " {$num}";
    }
}
