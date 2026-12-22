<?php

namespace App\Services\Assinaturas;

use DomainException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Cliente da API Ruk SiGN (https://sign-server-simba.ruk.com.br/docs/).
 * Autenticação: header x-api-key. A chave vem só do .env (RUK_SIGN_API_KEY).
 */
class RukSignClient
{
    public function configurado(): bool
    {
        return filled(config('services.ruk_sign.key'));
    }

    /** GET /test – dados do dono da chave */
    public function testar(): array
    {
        return $this->json($this->http()->get('/test'), 'testar a conexão');
    }

    /** GET /documents/account-status – se a chave tem plano ativo */
    public function statusConta(): array
    {
        return $this->json($this->http()->get('/documents/account-status'), 'consultar o plano');
    }

    /**
     * POST /documents/create-document (multipart).
     *
     * @param  array<int, array{conteudo: string, nome: string}>  $arquivos  PDFs (máximo 5)
     * @param  array<int, array>  $etapas  formato da RUK: role, email, phone_number, whatsapp, use_certificate, verification_type
     * @return string ID do documento na RUK
     */
    public function criarDocumento(string $titulo, string $descricao, array $arquivos, array $etapas, bool $seguirOrdem, bool $certificadoRuk): string
    {
        $req = $this->http(true);

        foreach ($arquivos as $arquivo) {
            $req = $req->attach('files', $arquivo['conteudo'], $arquivo['nome'], ['Content-Type' => 'application/pdf']);
        }

        $dados = $this->json($req->post('/documents/create-document', [
            'title' => $titulo,
            'description' => $descricao,
            'is_follow_filling_order' => $seguirOrdem ? 'true' : 'false',
            'use_ruk_certificate' => $certificadoRuk ? 'true' : 'false',
            'steps' => json_encode(array_values($etapas), JSON_UNESCAPED_UNICODE),
        ]), 'enviar o documento');

        if (empty($dados['document_id'])) {
            throw new DomainException('A RUK não devolveu o número do documento.');
        }

        return (string) $dados['document_id'];
    }

    /** Situação do documento: ['status' => 0..4, 'step' => n] */
    public function consultar(string $documentId): array
    {
        $dados = $this->json(
            $this->http()->get('/documents/list-documents-' . $this->sufixo(), ['document_id' => $documentId]),
            'consultar o documento'
        );

        $doc = $this->primeiro($dados, $documentId);
        if (!$doc) {
            throw new DomainException('Documento não encontrado na RUK.');
        }

        return ['status' => $this->codigoStatus($doc), 'step' => is_numeric($doc['step'] ?? null) ? (int) $doc['step'] : null];
    }

    /**
     * A especificação diz que "status" é número (0 a 4), mas a RUK responde em texto ("Concluído").
     * Aceita os dois. Texto desconhecido com "concluded_at" preenchido conta como concluído;
     * sem isso, para com erro em vez de deixar o documento esperando calado.
     */
    private function codigoStatus(array $doc): int
    {
        $status = $doc['status'] ?? null;

        if (is_numeric($status)) {
            return (int) $status;
        }

        $texto = mb_strtolower(trim(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $status) ?: ''));
        $codigo = match (true) {
            str_starts_with($texto, 'rascunho') => 0,
            str_starts_with($texto, 'enviado'), str_starts_with($texto, 'aguardando'), str_starts_with($texto, 'pendente') => 1,
            str_starts_with($texto, 'conclu') => 2,
            str_starts_with($texto, 'bloquead') => 3,
            str_starts_with($texto, 'rejeitad'), str_starts_with($texto, 'recusad') => 4,
            default => null,
        };

        if ($codigo === null && filled($doc['concluded_at'] ?? null)) {
            return 2;
        }
        if ($codigo === null) {
            throw new DomainException('A RUK devolveu uma situação desconhecida para o documento: "' . mb_substr((string) $status, 0, 60) . '".');
        }

        return $codigo;
    }

    /** Links do documento assinado: result_file (sem auditoria), merged_audit_file (com auditoria), result_audit_file */
    public function links(string $documentId): array
    {
        $dados = $this->json(
            $this->http()->get('/documents/get-valid-documents-link-' . $this->sufixo(), ['document_id' => $documentId]),
            'obter os links do documento assinado'
        );

        return $this->primeiro($dados, $documentId) ?? [];
    }

    /** Baixa um arquivo a partir do link devolvido pela RUK */
    public function baixar(string $url): string
    {
        $resp = Http::timeout(config('services.ruk_sign.timeout'))->get($url);

        if (!$resp->successful()) {
            throw new DomainException('Não foi possível baixar o arquivo assinado da RUK (HTTP ' . $resp->status() . ').');
        }

        return $resp->body();
    }

    /**
     * POST /documents/resend-document-step-by-customer – lembrete a quem ainda não assinou.
     * A API da RUK só tem esta rota (não existe "by-user"), por isso não usa sufixo().
     */
    public function reenviarLembrete(string $documentId): void
    {
        $this->json($this->http()->post('/documents/resend-document-step-by-customer', ['document_id' => $documentId]), 'reenviar o lembrete');
    }

    // ------------------------------------------------------------------

    private function http(bool $multipart = false): PendingRequest
    {
        if (!$this->configurado()) {
            throw new DomainException('A integração com a RUK não está configurada: falta a chave RUK_SIGN_API_KEY no .env do servidor.');
        }

        $req = Http::baseUrl(rtrim((string) config('services.ruk_sign.url'), '/'))
            ->withHeaders(['x-api-key' => config('services.ruk_sign.key')])
            ->acceptJson()
            ->timeout(config('services.ruk_sign.timeout'));

        return $multipart ? $req->asMultipart() : $req;
    }

    private function sufixo(): string
    {
        $conta = config('services.ruk_sign.conta');

        return match ($conta) {
            'user' => 'by-user',
            'customer' => 'by-customer',
            default => throw new DomainException('RUK_SIGN_CONTA no .env deve ser "user" (chave de conta pessoal) ou "customer" (chave de conta de empresa); está "' . $conta . '".'),
        };
    }

    private function json(Response $resp, string $acao): array
    {
        if ($resp->status() === 401) {
            throw new DomainException('A RUK recusou a chave de acesso (401). Confira RUK_SIGN_API_KEY no .env.');
        }
        if ($resp->status() === 403) {
            throw new DomainException('A RUK não permitiu ' . $acao . ' (403): limite do plano atingido ou plano vencido.');
        }
        if (!$resp->successful()) {
            throw new DomainException('Erro da RUK ao ' . $acao . ' (HTTP ' . $resp->status() . '): ' . mb_substr(trim($resp->body()), 0, 300));
        }

        $dados = $resp->json();

        return is_array($dados) ? $dados : ['valor' => $dados];
    }

    /**
     * Acha o documento pedido na resposta. Respostas reais da RUK (conferidas em 22/12/2026):
     * consulta = {success, documents: [...]}; links = {success, document: {...}}. Aceita também
     * lista pura ou {data: [...]}, como a especificação descreve. Só aceita o item cujo id é o
     * documento pedido: nunca "o primeiro da lista", para não guardar links ou PDF de outro documento.
     */
    private function primeiro(array $dados, string $documentId): ?array
    {
        $lista = $dados['data'] ?? $dados['documents'] ?? $dados['document'] ?? $dados;

        if (isset($lista['id']) || isset($lista['status']) || isset($lista['result_file'])) {
            $lista = [$lista];
        }

        foreach ($lista as $item) {
            if (is_array($item) && (string) ($item['id'] ?? '') === $documentId) {
                return $item;
            }
        }

        return null;
    }
}
