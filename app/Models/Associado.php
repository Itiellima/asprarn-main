<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Models\Scopes\RegionalScope;
use Illuminate\Database\Eloquent\Model;

class Associado extends Model
{
    use Auditavel;

    // Um associado pertence a um usuario
    protected $fillable = [
        'nome',
        'cpf',
        'rg',
        'org_expedidor',
        'nome_pai',
        'nome_mae',
        'dt_nasc',
        'estado_civil',
        'grau_instrucao',
        'graduacao',
        'nome_guerra',
        'nmr_praca',
        'matricula',
        'opm',
        'dependentes',
        'obs',
        'dt_inclusao'
    ];

    protected $casts = [
        'dt_nasc' => 'date',
        'dt_inclusao' => 'date',
        // Preenchido só pela desfiliação (MovimentacaoAssociadoService), nunca pelo formulário
        'desfiliado_em' => 'date',
    ];

    public function regional()
    {
        return $this->belongsTo(Regional::class);
    }

    public function descricaoAuditoria(): string
    {
        $cpf = preg_replace('/\D/', '', (string) $this->cpf);
        $cpf = strlen($cpf) === 11 ? '***.' . substr($cpf, 3, 3) . '.' . substr($cpf, 6, 3) . '-**' : '';

        return trim("{$this->nome} {$cpf}");
    }

    public function user()
    {
        return $this->hasOne(User::class);
    }

    // Um associado tem um endereco, contato, dados bancarios e situacao.
    public function endereco()
    {
        return $this->hasOne(Endereco::class);
    }

    public function contato()
    {
        return $this->hasOne(Contato::class);
    }

    public function dadosBancarios()
    {
        return $this->hasOne(DadosBancarios::class);
    }

    // Um associado pode ter muitos documentos, mensalidades, historicoSituacoes e pastas de documentos.
    public function historicoSituacoes()
    {
        return $this->hasMany(HistoricoSituacoes::class);
    }

    public function files()
    {
        return $this->morphMany(File::class, 'fileable');
    }

    public function pastaDocumentos()
    {
        return $this->hasMany(PastaDocumento::class);
    }

    public function planos()
    {
        return $this->belongsToMany(Plano::class, 'associado_plano')
            ->withPivot(['data_inicio', 'data_fim', 'ativo'])
            ->withTimestamps();
    }

    public function situacoes()
    {
        return $this->belongsToMany(Situacao::class, 'associado_situacao')
            ->withPivot(['data_inicio', 'data_fim', 'ativo'])
            ->withTimestamps();
    }

    public function mensalidades()
    {
        return $this->hasMany(Mensalidade::class);
    }

    public function pictureProfile()
    {
        return $this->hasOne(PictureProfile::class);
    }

    protected static function booted()
    {
        // Usuário de regional só enxerga os associados da própria regional
        static::addGlobalScope('regional', new RegionalScope());

        // Todo associado novo entra no relatório de filiações
        static::created(function ($associado) {
            app(\App\Services\MovimentacaoAssociadoService::class)->registrar(
                $associado,
                \App\Models\MovimentacaoAssociado::FILIACAO,
                $associado->dt_inclusao ?? now(),
                null,
                null,
                'cadastro'
            );
        });

        static::deleting(function ($associado) {
            // Apaga as pastas pelo Eloquent (e não só pelo cascade do banco)
            // para os documentos também serem removidos do armazenamento
            foreach ($associado->pastaDocumentos as $pasta) {
                $pasta->delete();
            }

            // Exclui o usuário vinculado ao associado (se existir)
            if ($associado->user) {
                $associado->user->delete();
            }
        });
    }

    public function notificacoes()
    {
        return $this->hasMany(Notificacao::class, 'associado_id');
    }

    public function pagamentos()
    {
        return $this->hasMany(Pagamento::class, 'associado_id');
    }

    public function comoNosEncontrou()
    {
        return $this->hasOne(ComoNosEncontrou::class, 'associado_id');
    }

    public function acoesJudiciais()
    {
        return $this->belongsToMany(AcaoJudicial::class, 'acao_judicial_associado')
            ->withTimestamps();
    }

    // Atendimentos com advogado do associado e dos dependentes dele
    public function atendimentos()
    {
        return $this->hasMany(Atendimento::class);
    }

    public function membro()
    {
        return $this->hasOne(DiretoriaMembro::class);
    }
}
