<?php

namespace App\Services\Documentos;

use App\Models\Associado;
use App\Models\DiretoriaMembro;
use App\Models\DocumentoAssociadoPedido;
use App\Models\DocumentoAssociadoTipo;
use App\Models\Notificacao;
use App\Models\User;
use App\Services\AuditoriaService;
use DomainException;
use Illuminate\Support\Collection;

/**
 * Declarações e documentos que o associado baixa pela Minha Página.
 * Se o documento exige autorização, o associado pede e a Presidência ou o diretor responsável
 * (cargo da Diretoria, que segue o mandato, ou uma pessoa) autoriza; aí ele baixa dentro do prazo.
 */
class DocumentoAssociadoService
{
    /** Documento e a tela de impressão que ele usa (resources/views/associado/pdf) */
    public const VIEWS = [
        'declaracao' => 'associado.pdf.declaracao-generica',
        'sesc' => 'associado.pdf.declaracao-sesc',
        'unp' => 'associado.pdf.unp',
        'declaracao-associado-promocao' => 'associado.pdf.declaracao-associado-promocao',
        'declaracao-hipossuficiencia-acp' => 'associado.pdf.declaracao-hipossuficiencia-acp',
        'declaracao-inexistencia-duplicidade-acp' => 'associado.pdf.declaracao-inexistencia-duplicidade-acp',
        'termo-de-adesao-acp' => 'associado.pdf.termo-de-adesao-acp',
        'beneficiarios-procuracao' => 'associado.pdf.beneficiarios-procuracao',
        'requerimento' => 'associado.pdf.requerimento',
        'desfiliacao' => 'associado.pdf.desfiliacao',
    ];

    public const ACP_PROMOCOES = '0838522-63.2023.8.20.5001';

    public function __construct(private AuditoriaService $auditoria)
    {
    }

    /** Cargos atuais da pessoa na Diretoria (mandato em vigor) */
    private function funcoesAtuais(User $user): array
    {
        if (!$user->associado_id) {
            return [];
        }

        return DiretoriaMembro::where('associado_id', $user->associado_id)->where('ativo', true)
            ->where(fn ($q) => $q->whereNull('fim_mandato')->orWhere('fim_mandato', '>=', now()->toDateString()))
            ->where(fn ($q) => $q->whereNull('inicio_mandato')->orWhere('inicio_mandato', '<=', now()->toDateString()))
            ->pluck('diretoria_funcoes_id')->filter()->all();
    }

    public function podeAutorizar(User $user, DocumentoAssociadoTipo $tipo): bool
    {
        if ($user->autorizaSozinho()) {
            return true;
        }

        return ($tipo->responsavel_user_id && (int) $tipo->responsavel_user_id === (int) $user->id)
            || ($tipo->diretoria_funcao_id && in_array((int) $tipo->diretoria_funcao_id, array_map("intval", $this->funcoesAtuais($user)), true));
    }

    /** Tipos que esta pessoa autoriza (para a caixa de pedidos) */
    public function tiposQueAutoriza(User $user): Collection
    {
        return DocumentoAssociadoTipo::all()->filter(fn ($t) => $this->podeAutorizar($user, $t))->pluck('id');
    }

    public function pendentesPara(User $user): int
    {
        $ids = $this->tiposQueAutoriza($user);

        return $ids->isEmpty() ? 0 : DocumentoAssociadoPedido::where('status', 'pendente')->whereIn('tipo_id', $ids)->count();
    }

    /** O associado pede. Sem exigência de autorização, já sai autorizado. */
    public function pedir(User $user, Associado $associado, DocumentoAssociadoTipo $tipo, ?string $finalidade): DocumentoAssociadoPedido
    {
        if (!$tipo->disponivel) {
            throw new DomainException('Este documento não está disponível pela Minha Página. Procure a secretaria da ASPRA.');
        }
        if ($associado->desfiliado_em && $tipo->chave !== 'desfiliacao') {
            throw new DomainException('Os documentos ficam disponíveis só para quem está no quadro de associados.');
        }
        $aberto = DocumentoAssociadoPedido::where('associado_id', $associado->id)->where('tipo_id', $tipo->id)
            ->where('status', 'pendente')->first();
        if ($aberto) {
            throw new DomainException('Você já tem um pedido deste documento aguardando autorização.');
        }

        $pedido = DocumentoAssociadoPedido::create([
            'associado_id' => $associado->id, 'tipo_id' => $tipo->id, 'pedido_por' => $user->id,
            'finalidade' => $finalidade ? mb_substr(trim($finalidade), 0, 300) : null,
            'status' => $tipo->exige_autorizacao ? 'pendente' : 'autorizado',
            'decidido_em' => $tipo->exige_autorizacao ? null : now(),
            'valido_ate' => $tipo->exige_autorizacao ? null : now()->addDays(max(1, $tipo->validade_dias))->toDateString(),
        ]);
        $this->auditoria->registrar('documento_pedido', [
            'recurso_tipo' => 'DocumentoAssociadoPedido', 'recurso_id' => $pedido->id,
            'recurso_descricao' => "{$tipo->nome} – {$associado->nome}",
        ]);

        return $pedido;
    }

    public function decidir(User $user, DocumentoAssociadoPedido $pedido, bool $autoriza, ?string $observacao): void
    {
        if (!$this->podeAutorizar($user, $pedido->tipo)) {
            throw new DomainException('Quem autoriza este documento é a Presidência ou ' . $pedido->tipo->quemAutoriza() . '.');
        }
        if ($pedido->status !== 'pendente') {
            throw new DomainException('Este pedido já foi decidido.');
        }
        if (!$autoriza && blank($observacao)) {
            throw new DomainException('Ao recusar, diga o motivo: o associado vai ver.');
        }
        $pedido->update([
            'status' => $autoriza ? 'autorizado' : 'recusado', 'decidido_por' => $user->id, 'decidido_em' => now(),
            'observacao' => $observacao ? mb_substr(trim($observacao), 0, 500) : null,
            'valido_ate' => $autoriza ? now()->addDays(max(1, $pedido->tipo->validade_dias))->toDateString() : null,
        ]);
        $this->auditoria->registrar($autoriza ? 'documento_autorizado' : 'documento_recusado', [
            'recurso_tipo' => 'DocumentoAssociadoPedido', 'recurso_id' => $pedido->id,
            'recurso_descricao' => "{$pedido->tipo->nome} – {$pedido->associado?->nome}" . ($observacao ? " ({$observacao})" : ''),
        ]);
        Notificacao::create([
            'associado_id' => $pedido->associado_id,
            'titulo' => $autoriza ? 'Documento autorizado' : 'Pedido de documento recusado',
            'mensagem' => $autoriza
                ? "Seu pedido de \"{$pedido->tipo->nome}\" foi autorizado. Baixe em Minha Página → Meus documentos até {$pedido->valido_ate->format('d/m/Y')}."
                : "Seu pedido de \"{$pedido->tipo->nome}\" não foi autorizado. Motivo: {$observacao}",
            'lida' => false,
        ]);
    }

    /** Texto do modelo com os dados do associado (escapados) no lugar dos campos */
    public function preencher(DocumentoAssociadoTipo $tipo, Associado $associado, ?string $finalidade = null): string
    {
        $associado->loadMissing(['endereco', 'regional']);
        $dados = [
            '[NOME]' => $associado->nome, '[CPF]' => $associado->cpf,
            '[RG]' => trim(($associado->rg ?? '') . ' ' . ($associado->org_expedidor ?? '')),
            '[MATRICULA]' => $associado->matricula, '[GRADUACAO]' => $associado->graduacao, '[NOME_GUERRA]' => $associado->nome_guerra,
            '[SITUACAO_MILITAR]' => \App\Support\Opcoes::rotulo('situacao_militar', $associado->situacao_militar),
            '[DATA_FILIACAO]' => $associado->dt_inclusao?->format('d/m/Y'), '[REGIONAL]' => $associado->regional?->nome ?? 'Sede',
            '[ENDERECO]' => method_exists($associado, 'enderecoCompleto') ? $associado->enderecoCompleto() : null,
            '[FINALIDADE]' => $finalidade, '[DATA]' => now()->format('d/m/Y'),
            '[DATA_EXTENSO]' => 'Natal/RN, ' . now()->locale('pt_BR')->translatedFormat('d \\d\\e F \\d\\e Y'),
        ];
        $html = \App\Support\HtmlSeguro::limpar((string) $tipo->modelo);
        foreach ($dados as $campo => $valor) {
            $html = str_replace($campo, e((string) ($valor ?? '')), $html);
        }

        return $html;
    }

    /** Tela de impressão: o texto escrito na configuração (se houver) ou a tela própria do documento */
    public function render(DocumentoAssociadoPedido $pedido)
    {
        $tipo = $pedido->tipo;
        $associado = Associado::withoutGlobalScopes()->with('endereco')->findOrFail($pedido->associado_id);
        $view = self::VIEWS[$tipo->chave] ?? null;
        if (blank($tipo->modelo) && (!$view || !view()->exists($view))) {
            throw new DomainException('Este documento ainda não tem texto. Peça à secretaria da ASPRA.');
        }
        $pedido->increment('downloads');
        $pedido->forceFill(['baixado_em' => now()])->save();

        return filled($tipo->modelo)
            ? view('documentos-associado.modelo', ['tipo' => $tipo, 'html' => $this->preencher($tipo, $associado, $pedido->finalidade)])
            : view($view, ['associado' => $associado, 'acp' => self::ACP_PROMOCOES]);
    }
}
