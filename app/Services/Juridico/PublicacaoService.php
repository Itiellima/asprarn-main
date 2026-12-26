<?php

namespace App\Services\Juridico;

use App\Models\Juridico\Publicacao;
use App\Models\User;
use App\Services\AuditoriaService;
use App\Services\Avisos\AvisoService;
use DomainException;

/**
 * "Jurídico informa": a equipe jurídica escreve; o(a) Coordenador(a) Jurídico(a) ou a Presidência publica.
 * Quem coordena também pode escrever e publicar direto.
 */
class PublicacaoService
{
    public const ESCREVEM = ['coordenador_juridico', 'advogado', 'secretaria_juridica', 'estagiario', 'presidente', 'presidente_deliberativo'];

    public function __construct(private AuditoriaService $auditoria)
    {
    }

    public function escreve(User $u): bool
    {
        return $u->hasAnyRole(self::ESCREVEM);
    }

    public function publica(User $u): bool
    {
        return $u->gestorDoSetorJuridico();
    }

    public function podeEditar(User $u, Publicacao $p): bool
    {
        return $this->publica($u) || ($p->autor_id === $u->id && in_array($p->status, ['rascunho', 'recusada'], true));
    }

    public function salvar(User $u, array $d, ?Publicacao $p = null): Publicacao
    {
        if (!$this->escreve($u) || ($p && !$this->podeEditar($u, $p))) {
            throw new DomainException('Você não pode alterar esta publicação.');
        }
        $dados = [
            'tipo' => $d['tipo'], 'titulo' => $d['titulo'], 'texto' => $d['texto'] ?? null, 'link_video' => $d['link_video'] ?? null,
            'link' => $d['link'] ?? null, 'aberta' => (bool) ($d['aberta'] ?? false),
        ];
        if ($this->publica($u)) {
            $dados['fixada'] = (bool) ($d['fixada'] ?? false);
        }
        if ($p) {
            $p->update($dados + ($p->status === 'recusada' ? ['status' => 'rascunho'] : []));
        } else {
            $p = Publicacao::create($dados + ['autor_id' => $u->id, 'status' => 'rascunho']);
        }

        return $p;
    }

    /** Quem escreveu manda para o Coordenador aprovar */
    public function enviar(User $u, Publicacao $p): void
    {
        if (!$this->podeEditar($u, $p) || !in_array($p->status, ['rascunho', 'recusada'], true)) {
            throw new DomainException('Esta publicação não pode ser enviada agora.');
        }
        $p->update(['status' => 'aguardando', 'motivo' => null]);
    }

    /** Coordenador(a) / Presidência: publicar (e avisar, se quiser), devolver para ajuste ou retirar do ar */
    public function decidir(User $u, Publicacao $p, string $acao, ?string $motivo = null, bool $avisar = false): int
    {
        if (!$this->publica($u)) {
            throw new DomainException('Quem publica é o(a) Coordenador(a) Jurídico(a) ou a Presidência.');
        }
        $avisados = 0;
        switch ($acao) {
            case 'publicar':
                if (!in_array($p->status, ['rascunho', 'aguardando', 'recusada', 'arquivada'], true)) {
                    throw new DomainException('Esta publicação já está no ar.');
                }
                $p->update(['status' => 'publicada', 'aprovado_por' => $u->id, 'publicada_em' => $p->publicada_em ?? now(), 'motivo' => null]);
                if ($avisar && !$p->avisados_em) {
                    $avisados = app(AvisoService::class)->enviar($u, [
                        'titulo' => 'Jurídico informa: ' . $p->titulo,
                        'mensagem' => \Illuminate\Support\Str::limit(trim(strip_tags((string) $p->texto)) ?: $p->tipoNome() . ' do Jurídico da ASPRA.', 300),
                        'tipo' => $p->tipo === 'divulgacao' ? 'divulgacao' : 'expediente', 'alcance' => 'todos',
                        'link' => route('minha-area.juridico-informa.show', $p),
                    ], jaAutorizado: true);
                    $p->update(['avisados_em' => now(), 'avisados' => $avisados]);
                }
                break;
            case 'devolver':
                if ($p->status !== 'aguardando') {
                    throw new DomainException('Só se devolve o que está aguardando aprovação.');
                }
                $p->update(['status' => 'recusada', 'motivo' => $motivo]);
                break;
            case 'retirar':
                if ($p->status !== 'publicada') {
                    throw new DomainException('Esta publicação não está no ar.');
                }
                $p->update(['status' => 'arquivada', 'motivo' => $motivo]);
                break;
            default:
                throw new DomainException('Ação inválida.');
        }
        $this->auditoria->registrar('juridico_publicacao_' . $acao, ['recurso_tipo' => 'PublicacaoJuridico', 'recurso_id' => $p->id,
            'recurso_descricao' => "{$p->tipoNome()}: {$p->titulo}" . ($motivo ? ". Motivo: {$motivo}" : '') . ($avisados ? ". Avisados: {$avisados}" : '')], $u);

        return $avisados;
    }
}
