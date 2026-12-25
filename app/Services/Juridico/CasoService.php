<?php

namespace App\Services\Juridico;

use App\Models\Associado;
use App\Models\Juridico\Andamento;
use App\Models\Juridico\Assinatura;
use App\Models\Juridico\Caso;
use App\Models\Juridico\Documento;
use App\Models\Juridico\Modelo;
use App\Models\Juridico\TipoCaso;
use App\Models\Juridico\Triagem;
use App\Models\User;
use App\Services\AuditoriaService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Regras do sistema jurídico (Etapa J1).
 *
 * Acesso:
 *  - a equipe (presidente, admin, advogados, estagiários, secretaria jurídica) vê os casos;
 *  - caso sigiloso: só os responsáveis pelo caso, as Presidências e o(a) Coordenador(a) Jurídico(a);
 *  - agem no caso: os responsáveis, a secretaria, o presidente e o admin.
 * Assinatura das peças: o estagiário assina, mas a peça só fica "assinada" com a assinatura de um advogado.
 */
class CasoService
{
    /** Mesmo disco dos documentos da ASPRA (SeaweedFS em produção): o disco local some a cada deploy */
    public const DISCO = 'documentos';

    /** Pasta do jurídico dentro do disco */
    public const PASTA = 'juridico';

    public const ARQUIVOS_ACEITOS = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/msword' => 'doc',
        'application/vnd.oasis.opendocument.text' => 'odt',
        'audio/ogg' => 'ogg',
        'audio/mpeg' => 'mp3',
        'audio/mp4' => 'm4a',
        'audio/x-m4a' => 'm4a',
        'video/mp4' => 'mp4',
    ];

    public function __construct(private AuditoriaService $auditoria, private GeradorPeca $gerador)
    {
    }

    // ================================================================= acesso

    public function ehEquipe(User $u): bool
    {
        return $u->ehEquipeJuridica();
    }

    public function podeVer(User $u, Caso $c): bool
    {
        if (!$this->ehEquipe($u)) {
            return false;
        }

        return !$c->sigiloso || $u->gestorDoSetorJuridico() || $c->responsaveis()->whereKey($u->id)->exists();
    }

    public function podeAgir(User $u, Caso $c): bool
    {
        return $this->podeVer($u, $c)
            && ($u->gestorDoSetorJuridico() || $u->hasRole('secretaria_juridica') || $c->responsaveis()->whereKey($u->id)->exists());
    }

    public function exigirAgir(User $u, Caso $c): void
    {
        if (!$this->podeAgir($u, $c)) {
            throw new DomainException('Só os responsáveis pelo caso, a secretaria jurídica e a presidência podem fazer isso.');
        }
        if ($c->encerrado()) {
            throw new DomainException('O caso está encerrado. Reabra-o para continuar.');
        }
    }

    /** Casos que o usuário pode ver */
    public function visiveis(User $u): Builder
    {
        return Caso::query()->when(!$u->gestorDoSetorJuridico(), fn ($q) => $q->where(fn ($q) => $q
            ->where('sigiloso', false)
            ->orWhereHas('responsaveis', fn ($r) => $r->whereKey($u->id))));
    }

    // ================================================================= casos

    public function abrir(User $u, array $dados): Caso
    {
        if (!$this->ehEquipe($u)) {
            throw new DomainException('Sem permissão para abrir casos.');
        }
        $tipo = TipoCaso::where('ativo', true)->findOrFail($dados['tipo_id']);

        if ($tipo->categoria === 'execucao' && empty($dados['caso_pai_id'])) {
            throw new DomainException('Execução individual precisa estar ligada à ação coletiva de origem.');
        }

        return DB::transaction(function () use ($u, $dados, $tipo) {
            $ano = (int) now()->format('Y');
            $seq = (int) Caso::where('ano', $ano)->lockForUpdate()->max('sequencial') + 1;

            $caso = Caso::create([
                'ano' => $ano,
                'sequencial' => $seq,
                'numero' => 'JUR-' . str_pad((string) $seq, 6, '0', STR_PAD_LEFT) . '/' . $ano,
                'titulo' => $dados['titulo'],
                'tipo_id' => $tipo->id,
                'categoria' => $tipo->categoria,
                'caso_pai_id' => $dados['caso_pai_id'] ?? null,
                'numero_processo' => $this->cnj($dados['numero_processo'] ?? null),
                'orgao' => $dados['orgao'] ?? null,
                'protocolo_aspra' => $dados['protocolo_aspra'] ?? null,
                'sigiloso' => (bool) ($dados['sigiloso'] ?? false),
                'resumo' => $dados['resumo'] ?? null,
                'aberto_por' => $u->id,
            ]);

            foreach ($dados['associados'] ?? [] as $id) {
                $caso->associados()->syncWithoutDetaching([(int) $id => ['papel' => $tipo->categoria === 'coletiva' ? 'substituido' : 'assistido']]);
            }
            $this->definirResponsaveis($caso, $dados['responsaveis'] ?? []);

            $this->andamento($caso, 'abertura', "Caso aberto por {$u->name} ({$tipo->nome}).", $u, true);

            return $caso;
        });
    }

    /** @param array<int, string> $responsaveis user_id => papel */
    public function definirResponsaveis(Caso $caso, array $responsaveis): void
    {
        $sync = [];
        foreach ($responsaveis as $id => $papel) {
            $user = User::find($id);
            // Só quem é da equipe jurídica pode ser responsável (e assim ver o caso sigiloso)
            if (!$user || !$user->ehEquipeJuridica()) {
                continue;
            }
            $papel = $user->ehAdvogado() ? 'advogado' : ($user->hasRole('estagiario') ? 'estagiario' : 'secretaria');
            $sync[$user->id] = ['papel' => $papel];
        }
        $caso->responsaveis()->sync($sync);
    }

    /**
     * Distribuição do caso pela coordenação (Coordenador(a) Jurídico(a) ou Presidências): troca os responsáveis,
     * mesmo em caso encerrado ou sigiloso. Fica no histórico interno do caso e na auditoria.
     * @param array<int, int> $ids
     */
    public function distribuir(User $u, Caso $caso, array $ids): void
    {
        if (!$u->gestorDoSetorJuridico()) {
            throw new DomainException('Só o(a) Coordenador(a) Jurídico(a) e as Presidências distribuem os casos.');
        }
        $antes = $caso->responsaveis()->pluck('name')->implode(', ') ?: 'ninguém';
        $this->definirResponsaveis($caso, collect($ids)->mapWithKeys(fn ($id) => [(int) $id => null])->all());
        $depois = $caso->responsaveis()->pluck('name')->implode(', ') ?: 'ninguém';
        if ($antes === $depois) {
            return;
        }
        $this->andamento($caso, 'distribuicao', "Distribuição por {$u->name}: {$antes} → {$depois}.", $u);
        $this->auditoria->registrar('juridico_caso_distribuido', [
            'recurso_tipo' => 'Caso', 'recurso_id' => $caso->id,
            'recurso_descricao' => "Caso {$caso->numero} distribuído",
            'antes' => ['responsaveis' => $antes], 'depois' => ['responsaveis' => $depois],
        ], $u);
    }

    public function atualizar(User $u, Caso $caso, array $dados): void
    {
        $this->exigirAgir($u, $caso);

        $caso->update([
            'titulo' => $dados['titulo'],
            'numero_processo' => $this->cnj($dados['numero_processo'] ?? null),
            'orgao' => $dados['orgao'] ?? null,
            'classe' => $dados['classe'] ?? $caso->classe,
            'instancia' => $dados['instancia'] ?? $caso->instancia,
            'magistrado' => $dados['magistrado'] ?? $caso->magistrado,
            'protocolo_aspra' => $dados['protocolo_aspra'] ?? null,
            'sigiloso' => (bool) ($dados['sigiloso'] ?? false),
            'resumo' => $dados['resumo'] ?? null,
        ]);
        // Última movimentação informada pela equipe (quando o CNJ não traz ou o processo é administrativo)
        if (filled($dados['ultima_movimentacao'] ?? null) && $dados['ultima_movimentacao'] !== $caso->getOriginal('ultima_movimentacao')) {
            $caso->forceFill(['ultima_movimentacao' => $dados['ultima_movimentacao'], 'ultima_movimentacao_em' => now()])->save();
            \App\Models\Juridico\Movimento::create(['caso_id' => $caso->id, 'data_hora' => now(), 'nome' => \Illuminate\Support\Str::limit($dados['ultima_movimentacao'], 250, ''),
                'decisao' => app(DataJudService::class)->ehDecisao($dados['ultima_movimentacao']), 'origem' => 'manual', 'chave' => hash('sha256', 'manual|' . now()->format('U.u') . '|' . $dados['ultima_movimentacao'])]);
        }
        if (array_key_exists('responsaveis', $dados)) {
            $this->definirResponsaveis($caso, $dados['responsaveis'] ?? []);
        }
    }

    public function mudarEtapa(User $u, Caso $caso, string $etapa, ?string $obs, bool $visivel): void
    {
        $this->exigirAgir($u, $caso);
        if (!array_key_exists($etapa, Caso::ETAPAS) || $etapa === 'encerrado') {
            throw new DomainException('Etapa inválida. Para encerrar, use "Encerrar caso".');
        }
        $antes = $caso->etapaDescricao();
        $caso->update(['etapa' => $etapa]);
        $this->andamento($caso, 'etapa', "Etapa: {$antes} → {$caso->etapaDescricao()}" . ($obs ? ". {$obs}" : '.'), $u, $visivel);
    }

    public function encerrar(User $u, Caso $caso, string $resultado, ?string $obs): void
    {
        $this->exigirAgir($u, $caso);
        if (!array_key_exists($resultado, Caso::RESULTADOS)) {
            throw new DomainException('Escolha o resultado do caso.');
        }
        $caso->update(['etapa' => 'encerrado', 'resultado' => $resultado, 'encerrado_em' => now()]);
        $this->andamento($caso, 'encerramento', "Caso encerrado: {$caso->resultadoDescricao()}" . ($obs ? ". {$obs}" : '.'), $u, true);
    }

    public function reabrir(User $u, Caso $caso, string $motivo): void
    {
        if (!$this->podeAgir($u, $caso)) {
            throw new DomainException('Sem permissão para reabrir.');
        }
        $caso->update(['etapa' => 'acompanhamento', 'resultado' => null, 'encerrado_em' => null]);
        $this->andamento($caso, 'reabertura', "Caso reaberto. Motivo: {$motivo}", $u, true);
    }

    public function vincularAssociado(User $u, Caso $caso, Associado $a, string $papel): void
    {
        $this->exigirAgir($u, $caso);
        $caso->associados()->syncWithoutDetaching([$a->id => ['papel' => $papel]]);
        $this->andamento($caso, 'associado', "Associado vinculado: {$a->nome}.", $u);
    }

    public function desvincularAssociado(User $u, Caso $caso, Associado $a): void
    {
        $this->exigirAgir($u, $caso);
        $caso->associados()->detach($a->id);
        $this->andamento($caso, 'associado', "Associado desvinculado: {$a->nome}.", $u);
    }

    public function nota(User $u, Caso $caso, string $texto, bool $visivel): void
    {
        if (!$this->podeAgir($u, $caso)) {
            throw new DomainException('Sem permissão.');
        }
        $this->andamento($caso, 'nota', $texto, $u, $visivel);
    }

    // ================================================================= documentos

    public function enviarDocumento(User $u, Caso $caso, UploadedFile $arquivo, array $dados): Documento
    {
        $this->exigirAgir($u, $caso);
        $doc = $this->guardar($caso, $arquivo, $dados['titulo'] ?? $arquivo->getClientOriginalName(), $dados['categoria'] ?? 'outro', [
            'exigido' => $dados['exigido'] ?? null,
            'origem' => 'upload',
            'enviado_por' => $u->id,
            'visivel_associado' => (bool) ($dados['visivel_associado'] ?? false),
            // Peça enviada (ex.: versão editada no Word) entra como rascunho, até um advogado assinar
            'status' => ($dados['categoria'] ?? '') === 'peca' ? 'rascunho' : 'ativo',
        ]);
        $this->andamento($caso, 'documento', "Documento juntado: {$doc->titulo}.", $u, $doc->visivel_associado);

        return $doc;
    }

    /** @return array{documento: Documento, faltando: string[], desconhecidos: string[]} */
    public function gerarPeca(User $u, Caso $caso, Modelo $modelo, ?Associado $associado, ?User $advogado, string $versao = 'word'): array
    {
        $this->exigirAgir($u, $caso);
        // Modelo em texto (escrito no sistema): preenche os campos e monta o Word no padrão de peça
        if (!$modelo->arquivo_word && filled($modelo->conteudo_html)) {
            if ($versao === 'visual_law') {
                throw new DomainException('Este modelo não tem versão Visual Law.');
            }
            $faltando = [];
            $html = $this->preencherHtml($modelo->conteudo_html, $this->gerador->valores($caso, $associado, $advogado, now()), $faltando);
            $doc = $this->salvarPecaHtml($u, $caso, $html, $modelo->nome . ($associado && $caso->associados()->count() > 1 ? " – {$associado->nome}" : ''), null, 'modelo', $modelo);

            return ['documento' => $doc, 'faltando' => $faltando, 'desconhecidos' => []];
        }
        $arquivoModelo = $versao === 'visual_law' ? $modelo->arquivo_visual_law : $modelo->arquivo_word;
        if (!$arquivoModelo || !Storage::disk(self::DISCO)->exists($arquivoModelo)) {
            throw new DomainException($versao === 'visual_law' ? 'Este modelo não tem versão Visual Law.' : 'Arquivo do modelo não encontrado.');
        }

        // O disco pode ser remoto (S3): o gerador trabalha numa cópia temporária local
        $local = $this->copiaLocal($arquivoModelo);
        try {
            $r = $this->gerador->gerar($local, $caso, $associado, $advogado);
        } finally {
            @unlink($local);
        }

        $titulo = $modelo->nome . ($versao === 'visual_law' ? ' (Visual Law)' : '') . ($associado && $caso->associados()->count() > 1 ? " – {$associado->nome}" : '');
        $caminho = self::PASTA . "/casos/{$caso->id}/" . Str::uuid() . '.docx';
        Storage::disk(self::DISCO)->put($caminho, $r['conteudo']);

        $doc = $caso->documentos()->create([
            // procuração, contrato e declaração são assinados pelo associado; o resto é peça do advogado
            'categoria' => match ($modelo->categoria) { 'procuracao', 'contrato' => $modelo->categoria, 'declaracao' => 'prova', default => 'peca' },
            'titulo' => $titulo,
            'arquivo' => $caminho,
            'nome_original' => Str::slug($titulo) . '.docx',
            'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'tamanho' => strlen($r['conteudo']),
            'hash' => hash('sha256', $r['conteudo']),
            'origem' => 'modelo',
            'modelo_id' => $modelo->id,
            'enviado_por' => $u->id,
            // peça fica em rascunho até a assinatura de um advogado; procuração e contrato são assinados pelo associado
            'status' => in_array($modelo->categoria, ['procuracao', 'contrato', 'declaracao'], true) ? 'ativo' : 'rascunho',
        ]);

        $this->andamento($caso, 'peca', "Peça gerada a partir do modelo \"{$modelo->nome}\" (v{$modelo->versao})"
            . ($r['faltando'] ? '. Campos sem dado: ' . implode(', ', $r['faltando']) : '.'), $u);
        $this->auditoria->registrar('gerou_peca', ['recurso_tipo' => 'Documento', 'recurso_id' => $doc->id, 'recurso_descricao' => $doc->descricaoAuditoria()], $u);

        return ['documento' => $doc, 'faltando' => $r['faltando'], 'desconhecidos' => $r['desconhecidos']];
    }

    /** Troca ${campo} no HTML pelos dados (escapados). Campo sem dado vira ________. */
    public function preencherHtml(string $html, array $valores, array &$faltando = []): string
    {
        $html = $this->gerador->juntarCampos(\App\Support\HtmlSeguro::limpar($html));

        return preg_replace_callback('/\$\{([a-z_.]+)\}/i', function ($m) use ($valores, &$faltando) {
            $k = strtolower($m[1]);
            if (!array_key_exists($k, $valores)) {
                return $m[0];
            }
            if ($valores[$k] === null || $valores[$k] === '') {
                $faltando[] = $k;

                return '________';
            }

            return e($valores[$k]);
        }, $html);
    }

    /**
     * Guarda no caso, como rascunho de peça em Word, o texto do editor (redigido com IA ou a partir de modelo em texto).
     * $timbre: modelo em Word cujo arquivo tem ${corpo} — o texto entra ali, com cabeçalho e rodapé do modelo.
     */
    public function salvarPecaHtml(User $u, Caso $caso, string $html, string $titulo, ?Modelo $timbre = null, string $origem = 'ia', ?Modelo $modeloBase = null): Documento
    {
        $this->exigirAgir($u, $caso);
        if (trim(strip_tags($html)) === '') {
            throw new DomainException('O texto da peça está vazio.');
        }
        $local = null;
        if ($timbre?->arquivo_word && Storage::disk(self::DISCO)->exists($timbre->arquivo_word)) {
            $local = $this->copiaLocal($timbre->arquivo_word);
        }
        try {
            $conteudo = app(\App\Support\HtmlParaDocx::class)->gerar($html, $local && \App\Support\HtmlParaDocx::temCampoCorpo($local) ? $local : null);
            if ($local) {
                // Os outros campos do timbre (${advogado.nome}, ${data.local_extenso}...) também são preenchidos
                $tmp = tempnam(sys_get_temp_dir(), 'peca');
                file_put_contents($tmp, $conteudo);
                $r = $this->gerador->gerar($tmp, $caso, $caso->associados()->first(), $caso->responsaveis()->wherePivot('papel', 'advogado')->first());
                $conteudo = $r['conteudo'];
                @unlink($tmp);
            }
        } finally {
            if ($local) {
                @unlink($local);
            }
        }

        $titulo = mb_substr(trim($titulo) ?: 'Peça', 0, 180);
        $caminho = self::PASTA . "/casos/{$caso->id}/" . Str::uuid() . '.docx';
        Storage::disk(self::DISCO)->put($caminho, $conteudo);
        $doc = $caso->documentos()->create([
            'categoria' => 'peca', 'titulo' => $titulo . ($origem === 'ia' ? ' (redigida com IA)' : ''),
            'arquivo' => $caminho, 'nome_original' => Str::slug($titulo) . '.docx',
            'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'tamanho' => strlen($conteudo), 'hash' => hash('sha256', $conteudo),
            'origem' => $origem === 'ia' ? 'ia' : 'modelo', 'modelo_id' => $modeloBase?->id, 'enviado_por' => $u->id, 'status' => 'rascunho',
        ]);
        $this->andamento($caso, 'peca', $origem === 'ia' ? "Peça redigida com IA e guardada como rascunho: {$doc->titulo}. Revisar e assinar." : "Peça gerada a partir do modelo em texto \"{$modeloBase?->nome}\".", $u);
        $this->auditoria->registrar('gerou_peca', ['recurso_tipo' => 'Documento', 'recurso_id' => $doc->id, 'recurso_descricao' => $doc->descricaoAuditoria()], $u);

        return $doc;
    }

    /** Assinatura interna da peça. Estagiário assina, mas só vale com a de um advogado. */
    public function assinar(User $u, Documento $doc, string $senha): Assinatura
    {
        $caso = $doc->caso;
        $this->exigirAgir($u, $caso);

        if ($doc->status === 'cancelado' || !$doc->ehPeca()) {
            throw new DomainException('Só peças recebem assinatura no sistema.');
        }
        if (!$u->ehAdvogado() && !$u->hasRole('estagiario')) {
            throw new DomainException('Só advogados e estagiários assinam peças.');
        }
        if ($doc->assinaturas()->where('user_id', $u->id)->exists()) {
            throw new DomainException('Você já assinou esta peça.');
        }
        if (!Hash::check($senha, $u->password)) {
            throw new DomainException('Senha incorreta.');
        }

        return DB::transaction(function () use ($u, $doc, $caso) {
            $papel = $u->ehAdvogado() ? 'advogado' : 'estagiario';
            $assinatura = $doc->assinaturas()->create([
                'user_id' => $u->id,
                'nome' => $u->name,
                'oab' => $u->oabFormatada(),
                'papel' => $papel,
                'codigo' => $this->novoCodigo(),
                'hash' => $doc->hash,
                'ip' => request()?->ip(),
                'assinado_em' => now(),
            ]);

            if ($papel === 'advogado' && $doc->status === 'rascunho') {
                $doc->update(['status' => 'assinado']);
            }

            $situacao = $doc->fresh()->status === 'assinado' ? '' : ' (aguardando a assinatura de um advogado)';
            $this->andamento($caso, 'assinatura', "Peça \"{$doc->titulo}\" assinada por {$u->name}" . ($u->oabFormatada() ? ", {$u->oabFormatada()}" : ' (estagiário)') . "{$situacao}.", $u);
            $this->auditoria->registrar('assinou', ['recurso_tipo' => 'Documento', 'recurso_id' => $doc->id, 'recurso_descricao' => $doc->descricaoAuditoria()], $u);

            return $assinatura;
        });
    }

    public function cancelarDocumento(User $u, Documento $doc, string $motivo): void
    {
        $this->exigirAgir($u, $doc->caso);
        $doc->update(['status' => 'cancelado', 'cancelado_motivo' => $motivo, 'incluir_protocolo' => false]);
        $this->andamento($doc->caso, 'documento', "Documento cancelado: {$doc->titulo}. Motivo: {$motivo}", $u);
    }

    /** Lista de documentos exigidos pelo tipo do caso e o que já chegou */
    public function checklist(Caso $caso): Collection
    {
        $docs = $caso->documentos->where('status', '!=', 'cancelado');

        return collect($caso->tipo->documentos_exigidos ?? [])->map(fn ($nome) => [
            'nome' => $nome,
            'documentos' => $docs->where('exigido', $nome)->values(),
        ]);
    }

    // ================================================================= pasta para protocolo

    /** @param array<int, int|null> $ordem documento_id => posição (null = fora do protocolo) */
    public function organizarProtocolo(User $u, Caso $caso, array $ordem): void
    {
        $this->exigirAgir($u, $caso);
        DB::transaction(function () use ($caso, $ordem) {
            foreach ($caso->documentos as $doc) {
                $pos = $ordem[$doc->id] ?? null;
                $doc->update(['incluir_protocolo' => $pos !== null && $doc->status !== 'cancelado', 'ordem_protocolo' => $pos]);
            }
        });
    }

    /** Documentos da pasta, na ordem, com os avisos de cada um */
    public function pastaProtocolo(Caso $caso): Collection
    {
        $limite = config('juridico.max_arquivo_protocolo_mb') * 1024 * 1024;

        return $caso->documentos()->with('assinaturas')->where('incluir_protocolo', true)->where('status', '!=', 'cancelado')
            ->orderBy('ordem_protocolo')->orderBy('id')->get()->values()
            ->map(function (Documento $d, $i) use ($limite) {
                $avisos = [];
                if (!$d->ehPdf()) {
                    $avisos[] = 'não é PDF: converta antes de protocolar';
                }
                if ($d->tamanho > $limite) {
                    $avisos[] = 'passa de ' . config('juridico.max_arquivo_protocolo_mb') . ' MB';
                }
                if ($d->status === 'rascunho') {
                    $avisos[] = 'peça ainda sem assinatura de advogado';
                }
                $d->nome_protocolo = str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) . ' - ' . Str::limit(preg_replace('/[^\pL\pN ._-]+/u', '', $d->titulo), 80, '') . '.' . pathinfo($d->arquivo, PATHINFO_EXTENSION);
                $d->avisos = $avisos;

                return $d;
            });
    }

    /** Zip com os arquivos numerados na ordem e um índice */
    public function zipProtocolo(User $u, Caso $caso): string
    {
        if (!$this->podeVer($u, $caso)) {
            throw new DomainException('Sem acesso.');
        }
        $pasta = $this->pastaProtocolo($caso);
        if ($pasta->isEmpty()) {
            throw new DomainException('A pasta para protocolo está vazia. Escolha os documentos e a ordem.');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'prot');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $indice = "Caso {$caso->numero} – {$caso->titulo}\n" . ($caso->numero_processo ? "Processo {$caso->numero_processo}\n" : '') . "\nDocumentos na ordem de juntada:\n";
        foreach ($pasta as $d) {
            $zip->addFromString($d->nome_protocolo, Storage::disk(self::DISCO)->get($d->arquivo));
            $indice .= "{$d->nome_protocolo}  ({$d->categoriaDescricao()}, {$d->tamanhoLegivel()})" . ($d->avisos ? '  ATENÇÃO: ' . implode('; ', $d->avisos) : '') . "\n";
        }
        $zip->addFromString('00 - Indice.txt', $indice);
        $zip->close();

        $this->auditoria->registrar('baixou', ['recurso_tipo' => 'Caso', 'recurso_id' => $caso->id, 'recurso_descricao' => "Pasta para protocolo do caso {$caso->numero}"], $u);

        return $tmp;
    }

    // ================================================================= triagem pelo link

    /** @return array{triagem: Triagem, token: string} o token só aparece aqui (no banco fica só o hash) */
    public function criarTriagem(User $u, Caso $caso, Associado $a, int $dias = 15): array
    {
        $this->exigirAgir($u, $caso);
        $caso->triagens()->where('associado_id', $a->id)->where('status', 'pendente')->update(['status' => 'cancelada']);

        $token = Str::random(40);
        $triagem = $caso->triagens()->create([
            'associado_id' => $a->id,
            'token_hash' => hash('sha256', $token),
            'expira_em' => now()->addDays($dias),
            'perguntas' => $caso->tipo->perguntas ?? [],
            'criada_por' => $u->id,
        ]);
        $this->andamento($caso, 'triagem', "Link de triagem enviado para {$a->nome} (vale até " . now()->addDays($dias)->format('d/m/Y') . ').', $u);

        return ['triagem' => $triagem, 'token' => $token];
    }

    public function triagemPorToken(string $token): ?Triagem
    {
        return Triagem::with('caso.tipo', 'associado')->where('token_hash', hash('sha256', $token))->first();
    }

    /** O associado confirma o CPF antes de ver as perguntas */
    public function conferirIdentidade(Triagem $t, string $cpf): bool
    {
        return preg_replace('/\D/', '', $cpf) === preg_replace('/\D/', '', (string) $t->associado->cpf);
    }

    /** @param array<string, UploadedFile> $arquivos  nome do documento exigido => arquivo */
    public function responderTriagem(Triagem $t, array $respostas, ?string $depoimento, array $arquivos, array $extras = []): void
    {
        if (!$t->valida()) {
            throw new DomainException('Este link não está mais valendo. Peça um novo à ASPRA.');
        }

        $perguntas = $t->perguntas ?? [];
        $limpas = [];
        foreach ($perguntas as $i => $p) {
            $valor = trim((string) ($respostas[$i] ?? ''));
            if (($p['obrigatoria'] ?? false) && $valor === '') {
                throw new DomainException("Responda: {$p['texto']}");
            }
            if (($p['tipo'] ?? '') === 'data' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $m)) {
                $valor = "{$m[3]}/{$m[2]}/{$m[1]}";
            }
            $limpas[$i] = ['pergunta' => $p['texto'], 'resposta' => mb_substr($valor, 0, 5000)];
        }
        foreach (array_merge($arquivos, $extras) as $arq) {
            $this->exigirArquivo($arq);
        }

        DB::transaction(function () use ($t, $limpas, $depoimento, $arquivos, $extras) {
            $caso = $t->caso;
            foreach ($arquivos as $nome => $arq) {
                $this->guardar($caso, $arq, (string) $nome, $this->categoriaPeloNome((string) $nome), [
                    'exigido' => (string) $nome, 'origem' => 'triagem', 'enviado_pelo_associado' => true, 'visivel_associado' => true,
                ]);
            }
            foreach ($extras as $arq) {
                $this->guardar($caso, $arq, 'Enviado pelo associado: ' . mb_substr($arq->getClientOriginalName(), 0, 120), 'outro', [
                    'origem' => 'triagem', 'enviado_pelo_associado' => true, 'visivel_associado' => true,
                ]);
            }
            $t->update([
                'respostas' => $limpas,
                'depoimento' => $depoimento ? mb_substr($depoimento, 0, 20000) : null,
                'status' => 'respondida',
                'respondida_em' => now(),
                'ip_resposta' => request()?->ip(),
            ]);
            $this->andamento($caso, 'triagem', "Triagem respondida pelo associado {$t->associado->nome}"
                . (count($arquivos) + count($extras) ? ' com ' . (count($arquivos) + count($extras)) . ' documento(s).' : '.'), null, true);
        });
    }

    // ================================================================= apoio

    /** Copia um arquivo do disco para um temporário local (o chamador apaga) */
    public function copiaLocal(string $caminho): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'jur');
        file_put_contents($tmp, Storage::disk(self::DISCO)->get($caminho));

        return $tmp;
    }

    public function andamento(Caso $caso, string $tipo, string $descricao, ?User $u, bool $visivel = false): Andamento
    {
        return Andamento::create([
            'caso_id' => $caso->id, 'tipo' => $tipo, 'descricao' => $descricao,
            'user_id' => $u?->id, 'user_nome' => $u?->name, 'visivel_associado' => $visivel,
        ]);
    }

    public function tipoReal(UploadedFile $arquivo): string
    {
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer((string) $arquivo->get());

        // .docx é um zip: o finfo às vezes diz só "application/zip"
        if (in_array($mime, ['application/zip', 'application/octet-stream'], true) && strtolower($arquivo->getClientOriginalExtension()) === 'docx') {
            $zip = new ZipArchive();
            if ($zip->open($arquivo->getRealPath()) === true && $zip->locateName('word/document.xml') !== false) {
                $zip->close();

                return 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
            }
        }

        return $mime;
    }

    public function exigirArquivo(UploadedFile $arquivo): void
    {
        if (!array_key_exists($this->tipoReal($arquivo), self::ARQUIVOS_ACEITOS)) {
            throw new DomainException("O arquivo {$arquivo->getClientOriginalName()} não é de um tipo aceito (PDF, imagem, Word, áudio ou vídeo).");
        }
        if ($arquivo->getSize() > config('juridico.max_upload_mb') * 1024 * 1024) {
            throw new DomainException("O arquivo {$arquivo->getClientOriginalName()} passa de " . config('juridico.max_upload_mb') . ' MB.');
        }
    }

    private function guardar(Caso $caso, UploadedFile $arquivo, string $titulo, string $categoria, array $extra): Documento
    {
        $this->exigirArquivo($arquivo);
        $mime = $this->tipoReal($arquivo);
        $conteudo = $arquivo->get();
        $caminho = self::PASTA . "/casos/{$caso->id}/" . Str::uuid() . '.' . self::ARQUIVOS_ACEITOS[$mime];
        Storage::disk(self::DISCO)->put($caminho, $conteudo);

        return $caso->documentos()->create($extra + [
            'categoria' => array_key_exists($categoria, Documento::CATEGORIAS) ? $categoria : 'outro',
            'titulo' => mb_substr($titulo, 0, 250),
            'arquivo' => $caminho,
            'nome_original' => mb_substr($arquivo->getClientOriginalName(), 0, 250),
            'mime' => $mime,
            'tamanho' => strlen($conteudo),
            'hash' => hash('sha256', $conteudo),
        ]);
    }

    private function categoriaPeloNome(string $nome): string
    {
        $n = Str::lower(Str::ascii($nome));

        return match (true) {
            str_contains($n, 'procura') => 'procuracao',
            str_contains($n, 'contracheque') || str_contains($n, 'ficha financeira') => 'contracheque',
            str_contains($n, 'ficha') || str_contains($n, 'avalia') => 'ficha_funcional',
            str_contains($n, 'comprovante') => 'comprovante',
            str_contains($n, 'notifica') || str_contains($n, 'portaria') => 'notificacao',
            str_contains($n, 'identidade') || str_contains($n, 'cpf') || str_contains($n, 'rg') || str_contains($n, 'cnh') => 'documento_pessoal',
            default => 'outro',
        };
    }

    /** Número CNJ: 0000000-00.0000.0.00.0000 (aceita só números) */
    public function cnj(?string $numero): ?string
    {
        $d = preg_replace('/\D/', '', (string) $numero);
        if ($d === '') {
            return null;
        }
        if (strlen($d) !== 20) {
            return trim((string) $numero);
        }

        return substr($d, 0, 7) . '-' . substr($d, 7, 2) . '.' . substr($d, 9, 4) . '.' . substr($d, 13, 1) . '.' . substr($d, 14, 2) . '.' . substr($d, 16, 4);
    }

    private function novoCodigo(): string
    {
        do {
            $c = strtoupper(Str::random(4) . '-' . Str::random(4) . '-' . Str::random(4));
        } while (Assinatura::where('codigo', $c)->exists());

        return $c;
    }
}
