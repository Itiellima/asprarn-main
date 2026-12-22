<?php

namespace App\Services\Assinaturas;

use App\Models\AssinaturaDocumento;
use App\Models\AssinaturaSignatario;
use App\Models\User;
use App\Services\AuditoriaService;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Fase 4 – assinatura de documentos.
 *
 * RUK: o PDF vai para a Ruk SiGN, que colhe as assinaturas. A RUK não avisa quando conclui,
 * então o sistema consulta (comando assinaturas:sincronizar, a cada 15 min, ou botão "Atualizar agora")
 * e, ao concluir, baixa e guarda o PDF assinado e o relatório de auditoria.
 *
 * gov.br: cada signatário, na ordem, baixa o PDF mais recente, assina em https://assinador.iti.br
 * e envia o PDF assinado de volta. O sistema guarda cada versão com o hash.
 */
class AssinaturaService
{
    /**
     * SeaweedFS (bucket privado "documentos"): o disco local do container é apagado a cada deploy,
     * e estes PDFs são prova das assinaturas.
     */
    public const DISCO = 'documentos';

    /** Mesmo limite do upload_max_filesize do PHP do container (docker/php.ini) */
    public const TAMANHO_MAX_MB = 10;

    public function __construct(private RukSignClient $ruk, private AuditoriaService $auditoria)
    {
    }

    /** Gestores do módulo */
    public static function podeGerenciar(User $user): bool
    {
        return $user->hasAnyRole(['presidente', 'presidente_deliberativo', 'admin', 'moderador', 'financeiro']);
    }

    public static function podeVer(User $user, AssinaturaDocumento $doc): bool
    {
        return self::podeGerenciar($user) || $doc->signatarios->contains('user_id', $user->id);
    }

    /**
     * @param  array<int, array{user_id?:int|null, nome:string, email?:string|null, telefone?:string|null, papel?:string, whatsapp?:bool, usar_certificado?:bool}>  $signatarios
     */
    public function criar(User $autor, array $dados, UploadedFile $pdf, array $signatarios, $origem = null): AssinaturaDocumento
    {
        $this->exigirPdf($pdf);

        if (count($signatarios) === 0) {
            throw new DomainException('Informe pelo menos um signatário.');
        }

        foreach ($signatarios as $s) {
            if (($dados['provedor'] ?? '') === 'ruk' && blank($s['email'] ?? null) && blank($s['telefone'] ?? null)) {
                throw new DomainException("Informe o e-mail ou o celular de {$s['nome']}: é por eles que a RUK envia o pedido de assinatura.");
            }
            if (($dados['provedor'] ?? '') === 'govbr' && blank($s['user_id'] ?? null)) {
                throw new DomainException("No gov.br cada signatário envia o próprio PDF pelo sistema: escolha um usuário cadastrado para {$s['nome']}.");
            }
        }

        $this->exigirSignatariosDiferentes($signatarios);

        return DB::transaction(function () use ($autor, $dados, $pdf, $signatarios, $origem) {
            $conteudo = $pdf->get();

            $doc = AssinaturaDocumento::create([
                'titulo' => $dados['titulo'],
                'descricao' => $dados['descricao'] ?? null,
                'provedor' => $dados['provedor'],
                'seguir_ordem' => (bool) ($dados['seguir_ordem'] ?? true),
                'certificado_ruk' => (bool) ($dados['certificado_ruk'] ?? false),
                'verificacao' => ($dados['verificacao'] ?? null) ?: null,
                'arquivo_original' => 'pendente',
                'hash_original' => hash('sha256', $conteudo),
                'criado_por' => $autor->id,
                'origem_type' => $origem ? $origem->getMorphClass() : null,
                'origem_id' => $origem?->getKey(),
            ]);

            $caminho = "assinaturas/{$doc->id}/original.pdf";
            Storage::disk(self::DISCO)->put($caminho, $conteudo);
            $doc->forceFill(['arquivo_original' => $caminho])->saveQuietly();

            foreach (array_values($signatarios) as $i => $s) {
                $doc->signatarios()->create([
                    'user_id' => $s['user_id'] ?? null,
                    'nome' => $s['nome'],
                    'email' => $s['email'] ?? null,
                    'telefone' => $this->soDigitos($s['telefone'] ?? null),
                    'papel' => $s['papel'] ?? 'SIGNER',
                    'ordem' => $i + 1,
                    'whatsapp' => (bool) ($s['whatsapp'] ?? false),
                    'usar_certificado' => (bool) ($s['usar_certificado'] ?? false),
                ]);
            }

            return $doc->fresh('signatarios');
        });
    }

    /** RUK: envia o documento. gov.br: libera para o primeiro signatário. */
    public function enviar(AssinaturaDocumento $doc, User $autor): void
    {
        if (!in_array($doc->status, ['rascunho', 'erro'], true)) {
            throw new DomainException('Este documento já foi enviado.');
        }

        if ($doc->provedor === 'govbr') {
            $doc->forceFill(['status' => 'enviado', 'enviado_em' => now(), 'erro' => null])->save();
            $this->registrar('assinatura_enviada', $doc, $autor, 'liberado para assinatura no gov.br');

            return;
        }

        $etapas = $doc->signatarios->map(fn (AssinaturaSignatario $s) => array_filter([
            'role' => $s->papel,
            'email' => $s->email,
            'phone_number' => $s->telefone ? $this->comDdi($s->telefone) : null,
            'whatsapp' => $s->whatsapp,
            'use_certificate' => $s->usar_certificado,
            'verification_type' => $doc->verificacao,
        ], fn ($v) => $v !== null && $v !== ''))->all();

        try {
            $id = $this->ruk->criarDocumento(
                $doc->titulo,
                $doc->descricao ?: $doc->titulo,
                [['conteudo' => Storage::disk(self::DISCO)->get($doc->arquivo_original), 'nome' => $this->nomeArquivo($doc)]],
                $etapas,
                $doc->seguir_ordem,
                $doc->certificado_ruk
            );
        } catch (DomainException $e) {
            $doc->forceFill(['status' => 'erro', 'erro' => $e->getMessage()])->save();
            throw $e;
        }

        $doc->forceFill(['status' => 'enviado', 'ruk_document_id' => $id, 'ruk_status' => 1, 'enviado_em' => now(), 'erro' => null])->save();
        $this->registrar('assinatura_enviada', $doc, $autor, "enviado à RUK (documento {$id})");
    }

    /** Consulta a RUK e, se concluído, guarda o PDF assinado. Devolve o status atual. */
    public function sincronizar(AssinaturaDocumento $doc): string
    {
        if ($doc->provedor !== 'ruk' || !$doc->ruk_document_id || !$doc->pendente()) {
            return $doc->status;
        }

        $situacao = $this->ruk->consultar($doc->ruk_document_id);
        $novo = AssinaturaDocumento::STATUS_RUK[$situacao['status']] ?? $doc->status;

        $doc->forceFill([
            'ruk_status' => $situacao['status'],
            'ruk_etapa' => $situacao['step'],
            'ultima_consulta_em' => now(),
        ])->saveQuietly();

        if ($novo === 'concluido') {
            $this->guardarAssinado($doc);
        } elseif (in_array($novo, ['rejeitado', 'bloqueado'], true)) {
            $doc->forceFill(['status' => $novo])->save();
        }

        return $doc->status;
    }

    /** Todos os pendentes na RUK (chamado pelo agendador / n8n). Devolve um resumo. */
    public function sincronizarPendentes(): array
    {
        $resumo = ['consultados' => 0, 'concluidos' => 0, 'erros' => []];

        if (!$this->ruk->configurado()) {
            return $resumo + ['aviso' => 'RUK não configurada'];
        }

        AssinaturaDocumento::where('provedor', 'ruk')->where('status', 'enviado')->whereNotNull('ruk_document_id')
            ->with('signatarios')->orderBy('ultima_consulta_em')->limit(50)->get()
            ->each(function (AssinaturaDocumento $doc) use (&$resumo) {
                $resumo['consultados']++;
                try {
                    if ($this->sincronizar($doc) === 'concluido') {
                        $resumo['concluidos']++;
                    }
                } catch (Throwable $e) {
                    $doc->forceFill(['ultima_consulta_em' => now(), 'erro' => $e->getMessage()])->saveQuietly();
                    $resumo['erros'][] = "#{$doc->id}: {$e->getMessage()}";
                }
            });

        return $resumo;
    }

    /**
     * Exclui um documento que ainda não foi para assinatura (rascunho, ou erro antes de a RUK aceitar),
     * junto com o PDF no SeaweedFS. A exclusão fica na auditoria (trait Auditavel do model).
     */
    public function excluirRascunho(AssinaturaDocumento $doc): void
    {
        if (!in_array($doc->status, ['rascunho', 'erro'], true) || $doc->ruk_document_id || $doc->enviado_em) {
            throw new DomainException('Só dá para excluir documento que ainda não foi enviado para assinatura.');
        }

        $doc->delete(); // signatários saem junto (cascadeOnDelete na migration)

        // Depois do banco: se apagar o arquivo falhar, sobra só um PDF órfão, nunca um registro sem PDF
        Storage::disk(self::DISCO)->deleteDirectory("assinaturas/{$doc->id}");
    }

    public function lembrete(AssinaturaDocumento $doc): void
    {
        if ($doc->provedor !== 'ruk' || !$doc->pendente()) {
            throw new DomainException('Só dá para reenviar o lembrete de documento aguardando assinatura na RUK.');
        }

        $this->ruk->reenviarLembrete($doc->ruk_document_id);
    }

    /** gov.br: o signatário envia o PDF que assinou no assinador do gov.br */
    public function receberGovbr(AssinaturaSignatario $signatario, UploadedFile $pdf, User $quem): void
    {
        $doc = $signatario->documento()->with('signatarios')->first();

        if ($doc->provedor !== 'govbr' || !$doc->pendente()) {
            throw new DomainException('Este documento não está aguardando assinaturas pelo gov.br.');
        }
        if ($signatario->assinado_em) {
            throw new DomainException('Esta assinatura já foi enviada.');
        }
        if ($doc->seguir_ordem && $doc->proximoGovbr()?->id !== $signatario->id) {
            throw new DomainException('Ainda não é a vez deste signatário: as assinaturas seguem a ordem definida.');
        }
        if ($signatario->user_id !== $quem->id && !self::podeGerenciar($quem)) {
            throw new DomainException('Só o próprio signatário pode enviar a assinatura dele.');
        }

        $this->exigirPdf($pdf);
        $conteudo = $pdf->get();

        // O PDF assinado digitalmente traz o dicionário de assinatura (/ByteRange); sem ele, não foi assinado
        if (!str_contains($conteudo, '/ByteRange')) {
            throw new DomainException('Este PDF não tem assinatura digital. Assine no gov.br (assinador.iti.br) e envie o arquivo que ele gerar.');
        }

        $hash = hash('sha256', $conteudo);
        if ($hash === $doc->hash_original || $doc->signatarios->contains('hash_govbr', $hash)) {
            throw new DomainException('Este arquivo é igual a uma versão já enviada. Envie o PDF que o gov.br gerou depois da sua assinatura.');
        }

        DB::transaction(function () use ($doc, $signatario, $conteudo, $hash, $quem) {
            $caminho = "assinaturas/{$doc->id}/govbr_{$signatario->ordem}_{$signatario->id}.pdf";
            Storage::disk(self::DISCO)->put($caminho, $conteudo);

            $signatario->forceFill(['arquivo_govbr' => $caminho, 'hash_govbr' => $hash, 'assinado_em' => now(), 'enviado_por' => $quem->id])->save();
            $this->registrar('assinou', $doc, $quem, "assinatura gov.br de {$signatario->nome}");

            $doc->load('signatarios');
            if ($doc->signatarios->every(fn ($s) => $s->assinado_em !== null)) {
                $doc->forceFill(['status' => 'concluido', 'concluido_em' => now(), 'arquivo_assinado' => $caminho, 'hash_assinado' => $hash])->save();
            }
        });
    }

    /** Documentos que o usuário precisa assinar pelo gov.br agora */
    public function pendentesDoUsuario(User $user): Collection
    {
        return AssinaturaSignatario::with('documento.signatarios')
            ->where('user_id', $user->id)->whereNull('assinado_em')
            ->whereHas('documento', fn ($q) => $q->where('provedor', 'govbr')->where('status', 'enviado'))
            ->get()
            ->filter(fn ($s) => !$s->documento->seguir_ordem || $s->documento->proximoGovbr()?->id === $s->id);
    }

    // ------------------------------------------------------------------

    private function guardarAssinado(AssinaturaDocumento $doc): void
    {
        $links = $this->ruk->links($doc->ruk_document_id);

        if (empty($links['result_file'])) {
            throw new DomainException('A RUK marcou o documento como concluído, mas ainda não liberou o PDF assinado.');
        }

        $disco = Storage::disk(self::DISCO);
        $assinado = $this->ruk->baixar($links['result_file']);
        $disco->put("assinaturas/{$doc->id}/assinado.pdf", $assinado);

        $auditoria = null;
        if (!empty($links['merged_audit_file'])) {
            $disco->put("assinaturas/{$doc->id}/assinado_com_auditoria.pdf", $this->ruk->baixar($links['merged_audit_file']));
            $auditoria = "assinaturas/{$doc->id}/assinado_com_auditoria.pdf";
        }

        $doc->forceFill([
            'status' => 'concluido',
            'concluido_em' => now(),
            'arquivo_assinado' => "assinaturas/{$doc->id}/assinado.pdf",
            'arquivo_auditoria' => $auditoria,
            'hash_assinado' => hash('sha256', $assinado),
            'erro' => null,
        ])->save();

        $doc->signatarios()->whereNull('assinado_em')->update(['assinado_em' => now()]);
    }

    /**
     * A RUK recusa o documento inteiro se duas etapas têm o mesmo e-mail ou celular
     * ("Existem dois ou mais etapas com o mesmo e-mail ou telefone"). Barra antes de salvar.
     */
    private function exigirSignatariosDiferentes(array $signatarios): void
    {
        $vistos = ['user_id' => [], 'email' => [], 'telefone' => []];
        $rotulos = ['user_id' => 'o mesmo usuário', 'email' => 'o mesmo e-mail', 'telefone' => 'o mesmo celular'];

        foreach (array_values($signatarios) as $i => $s) {
            $tel = $this->soDigitos($s['telefone'] ?? null);
            $chaves = [
                'user_id' => filled($s['user_id'] ?? null) ? (string) $s['user_id'] : null,
                'email' => filled($s['email'] ?? null) ? mb_strtolower(trim($s['email'])) : null,
                'telefone' => $tel ? $this->comDdi($tel) : null,
            ];

            foreach ($chaves as $campo => $valor) {
                if ($valor === null) {
                    continue;
                }
                if (isset($vistos[$campo][$valor])) {
                    $outro = $vistos[$campo][$valor];
                    throw new DomainException("Os signatários {$outro['n']} ({$outro['nome']}) e " . ($i + 1) . " ({$s['nome']}) estão com {$rotulos[$campo]}. "
                        . 'Cada pessoa assina uma vez só, com e-mail e celular próprios.');
                }
                $vistos[$campo][$valor] = ['n' => $i + 1, 'nome' => $s['nome']];
            }
        }
    }

    private function exigirPdf(UploadedFile $pdf): void
    {
        if (!str_starts_with((string) $pdf->get(), '%PDF')) {
            throw new DomainException('O arquivo precisa ser um PDF.');
        }
        if ($pdf->getSize() > self::TAMANHO_MAX_MB * 1024 * 1024) {
            throw new DomainException('O PDF passa de ' . self::TAMANHO_MAX_MB . ' MB.');
        }
    }

    private function registrar(string $evento, AssinaturaDocumento $doc, User $user, string $detalhe): void
    {
        $this->auditoria->registrar($evento, [
            'recurso_tipo' => 'AssinaturaDocumento',
            'recurso_id' => $doc->id,
            'recurso_descricao' => "{$doc->titulo} – {$detalhe}",
        ], $user);
    }

    private function nomeArquivo(AssinaturaDocumento $doc): string
    {
        $base = trim(preg_replace('/[^A-Za-z0-9 _-]+/', '', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $doc->titulo)) ?: 'documento');

        return mb_substr($base, 0, 80) . '.pdf';
    }

    private function soDigitos(?string $tel): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $tel);

        return $d === '' ? null : $d;
    }

    private function comDdi(string $tel): string
    {
        return str_starts_with($tel, '55') && strlen($tel) >= 12 ? $tel : '55' . $tel;
    }
}
