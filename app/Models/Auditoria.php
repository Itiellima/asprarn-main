<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Registro de auditoria. Só é gravado: o sistema nunca altera nem apaga um registro.
 * Quem grava é App\Services\AuditoriaService.
 */
class Auditoria extends Model
{
    protected $table = 'auditorias';

    public const UPDATED_AT = null;

    public const EVENTOS = [
        'criado' => ['Criou', 'success'],
        'alterado' => ['Alterou', 'primary'],
        'excluido' => ['Excluiu', 'danger'],
        'login' => ['Entrou no sistema', 'info'],
        'logout' => ['Saiu do sistema', 'secondary'],
        'login_falhou' => ['Tentativa de login falhou', 'warning'],
        'senha_alterada' => ['Trocou a senha', 'info'],
        'perfis_alterados' => ['Alterou perfis', 'primary'],
        'aprovacao_solicitada' => ['Pediu autorização', 'warning'],
        'aprovacao_aprovada' => ['Autorizou', 'success'],
        'aprovacao_recusada' => ['Recusou', 'danger'],
        'exportou' => ['Exportou dados', 'dark'],
        'assinou' => ['Assinou', 'success'],
        'assinatura_enviada' => ['Enviou para assinatura', 'primary'],
        'ajuste_liberado' => ['Liberou ajuste em mês fechado', 'warning'],
        'ajuste_encerrado' => ['Encerrou ajuste em mês fechado', 'info'],
        'setor_incluido' => ['Incluiu em setor do Protocolo', 'primary'],
        'delegacao_alterada' => ['Alterou autorizações delegadas', 'warning'],
        'dois_fatores_zerado' => ['Zerou a verificação em duas etapas', 'danger'],
        'equipe_criada' => ['Criou usuário da equipe', 'primary'],
        'acesso_criado' => ['Criou o acesso de um associado', 'primary'],
        'configuracao_alterada' => ['Alterou configuração', 'warning'],
        'documento_pedido' => ['Pediu documento', 'secondary'],
        'ia_dados_liberados' => ['Liberou dados pessoais para a IA', 'danger'],
        'documento_autorizado' => ['Autorizou documento', 'success'],
        'documento_recusado' => ['Recusou documento', 'danger'],
        'acesso_reenviado' => ['Reenviou o link de acesso', 'info'],
        'desfiliacao_conferida' => ['Conferiu desfiliação da carga inicial', 'info'],
        'setor_removido' => ['Retirou de setor do Protocolo', 'secondary'],
        'acessou_dados' => ['Consultou dados (Jurídico)', 'info'],
        'baixou' => ['Baixou documento', 'dark'],
        'gerou_peca' => ['Gerou peça (Jurídico)', 'primary'],
        'reuniao_marcada' => ['Marcou reunião por vídeo', 'primary'],
        'reuniao_convite' => ['Convidou para reunião por vídeo', 'info'],
        'reuniao_entrada' => ['Entrou na sala de espera da reunião', 'info'],
        'reuniao_entrada_negada' => ['Entrada na reunião negada (CPF não confere)', 'danger'],
        'reuniao_admitido' => ['Aceitou participante na reunião', 'success'],
        'reuniao_recusado' => ['Recusou participante na reunião', 'warning'],
        'reuniao_votacao_aberta' => ['Abriu votação na reunião', 'primary'],
        'reuniao_encerrada' => ['Encerrou reunião por vídeo', 'dark'],
        'video_gravacao_autorizada' => ['Autorizou a gravação do atendimento', 'success'],
        'video_gravacao_recusada' => ['Não autorizou a gravação do atendimento', 'warning'],
        'video_gravacao_assistida' => ['Assistiu à gravação do atendimento', 'info'],
        'video_encerrado_automatico' => ['Atendimento por vídeo encerrado automaticamente', 'dark'],
        'reuniao_encerrada_automatica' => ['Reunião por vídeo encerrada automaticamente', 'dark'],
        'gravacao_excluida' => ['Excluiu gravação de vídeo', 'danger'],
        'auditoria_iniciada' => ['Início da auditoria oficial (testes apagados)', 'dark'],
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'antes' => 'array',
        'depois' => 'array',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Registro de auditoria não pode ser alterado.'));
        static::deleting(fn () => throw new LogicException('Registro de auditoria não pode ser apagado.'));
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function regional()
    {
        return $this->belongsTo(Regional::class);
    }

    public function eventoDescricao(): string
    {
        return self::EVENTOS[$this->evento][0] ?? $this->evento;
    }

    public function eventoCor(): string
    {
        return self::EVENTOS[$this->evento][1] ?? 'secondary';
    }

    /** Campos que mudaram: [campo => [antes, depois]] */
    public function diferencas(): array
    {
        $antes = $this->antes ?? [];
        $depois = $this->depois ?? [];
        $campos = array_unique(array_merge(array_keys($antes), array_keys($depois)));

        $resultado = [];
        foreach ($campos as $campo) {
            $resultado[$campo] = [$antes[$campo] ?? null, $depois[$campo] ?? null];
        }

        return $resultado;
    }
}
