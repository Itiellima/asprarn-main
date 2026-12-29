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

    /** Situação do militar na corporação, ou pensionista (não é a situação na associação: essa é desfiliado_em) */
    public const SITUACOES_MILITARES = [
        'ativo' => 'Militar da ativa',
        'reserva' => 'Reserva remunerada',
        'reformado' => 'Reformado',
        'pensionista' => 'Pensionista',
    ];

    protected $casts = [
        'dt_nasc' => 'date',
        'dt_inclusao' => 'date',
        // Preenchido só pela desfiliação (MovimentacaoAssociadoService), nunca pelo formulário
        'desfiliado_em' => 'date',
        // Por onde recebe os avisos (Minha Página → Meus avisos ou a equipe na ficha)
        'aviso_whatsapp' => 'boolean',
        'aviso_email' => 'boolean',
        'aviso_divulgacoes' => 'boolean',
        'aviso_app' => 'boolean',
        'avisos_alterados_em' => 'datetime',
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

    /** Plano em vigor hoje (ativo e dentro das datas), ou null */
    public function planoAtual(): ?Plano
    {
        return $this->planos()->wherePivot('ativo', true)
            ->where(fn ($q) => $q->whereNull('associado_plano.data_fim')->orWhere('associado_plano.data_fim', '>=', now()->toDateString()))
            ->where(fn ($q) => $q->whereNull('associado_plano.data_inicio')->orWhere('associado_plano.data_inicio', '<=', now()->toDateString()))
            ->orderByDesc('associado_plano.data_inicio')->first();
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

    // ================================================================= Jurídico

    /** Casos do Jurídico ASPRA em que o associado aparece */
    public function casosJuridicos()
    {
        return $this->belongsToMany(Juridico\Caso::class, 'jur_caso_associado', 'associado_id', 'caso_id')->withPivot('papel');
    }

    public function cpfFormatado(): string
    {
        $c = preg_replace('/\D/', '', (string) $this->cpf);

        return strlen($c) === 11 ? substr($c, 0, 3) . '.' . substr($c, 3, 3) . '.' . substr($c, 6, 3) . '-' . substr($c, 9) : (string) $this->cpf;
    }

    public function enderecoCompleto(): ?string
    {
        $e = $this->endereco;
        if (!$e || !$e->logradouro) {
            return null;
        }

        return trim(collect([
            $e->logradouro . ($e->nmr ? ", nº {$e->nmr}" : ''),
            $e->complemento,
            $e->bairro,
            trim(($e->cidade ?? '') . ($e->uf ? "/{$e->uf}" : '')),
            $e->cep ? 'CEP ' . $e->cep : null,
        ])->filter()->join(', '));
    }

    /**
     * Situação para o jurídico: desfiliado (pela data de desfiliação) ou as etiquetas de situação
     * do cadastro (ex.: "ATIVO, RESERVA"). Nulo se não houver nenhuma.
     */
    public function situacaoDescricao(): ?string
    {
        if ($this->desfiliado_em) {
            return 'Desfiliado em ' . $this->desfiliado_em->format('d/m/Y');
        }

        return $this->situacoes->pluck('nome')->filter()->join(', ') ?: null;
    }

    /** Busca pelo CPF só com os números (há cadastros antigos com o CPF com pontos e traço) */
    public function scopeDoCpf($query, ?string $cpf)
    {
        return $query->whereRaw("REPLACE(REPLACE(REPLACE(cpf, '.', ''), '-', ''), ' ', '') = ?", [preg_replace('/\D/', '', (string) $cpf) ?: '-']);
    }

    /**
     * Categoria do associado (Estatuto, arts. 50 a 52). Votam os efetivos e as viúvas(os) efetivas(os);
     * beneméritos, honorários e alunos não votam. Todos começam como efetivo (padrão da coluna).
     */
    public const CATEGORIAS = [
        'efetivo' => 'Efetivo',
        'viuva_efetiva' => 'Viúva(o) efetiva(o)',
        'benemerito' => 'Benemérito',
        'honorario' => 'Honorário',
        'aluno' => 'Aluno',
    ];

    public const CATEGORIAS_VOTAM = ['efetivo', 'viuva_efetiva'];

    public function categoriaDescricao(): string
    {
        return \App\Support\Opcoes::rotulo('categoria_associado', $this->categoria ?? 'efetivo') ?? (string) $this->categoria;
    }

    /** Linhas da folha de votação (Votação ASPRA) em que o associado aparece */
    public function eleitorVotacoes()
    {
        return $this->hasMany(Votacao\Eleitor::class, 'associado_id');
    }

    /** Conversas de atendimento pelo WhatsApp */
    public function conversasWhatsapp()
    {
        return $this->hasMany(Whatsapp\Conversa::class, 'associado_id');
    }
}
