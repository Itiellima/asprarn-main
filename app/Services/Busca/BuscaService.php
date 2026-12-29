<?php

namespace App\Services\Busca;

use App\Helpers\CpfHelper;
use App\Models\Associado;
use App\Models\ProtocoloDocumento;
use App\Models\ProtocoloTipoDocumento;
use App\Models\User;
use App\Services\Juridico\CasoService;
use App\Services\Protocolo\ProtocoloService;
use App\Services\Video\ReuniaoService;
use App\Support\Opcoes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Busca do painel ("O que você quer fazer?"): acha associados, processos, documentos, casos e reuniões, sem IA.
 * Cada grupo usa a regra de acesso que já vale na tela dele: ninguém acha aqui o que não pode abrir.
 * As telas do menu são achadas no próprio navegador (o menu já mostra só o que o perfil pode).
 */
class BuscaService
{
    /** Os mesmos perfis das rotas de cada área: não adianta mostrar um link que daria "sem permissão" */
    public const VEEM_ASSOCIADOS = ['presidente', 'presidente_deliberativo', 'admin', 'moderador'];
    private const VEEM_PROTOCOLO = ['presidente', 'presidente_deliberativo', 'admin', 'moderador', 'financeiro', 'conselho_fiscal', 'comissao', 'membro_setor'];
    private const VEEM_JURIDICO = ['presidente', 'presidente_deliberativo', 'coordenador_juridico', 'advogado', 'estagiario', 'secretaria_juridica'];

    public const POR_GRUPO = 6;

    /** Palavras que não ajudam a achar nada */
    private const VAZIAS = ['de', 'do', 'da', 'dos', 'das', 'ao', 'aos', 'no', 'na', 'nos', 'nas', 'em', 'os', 'as', 'um', 'uma', 'tal',
        'para', 'com', 'por', 'pelo', 'pela', 'que', 'sobre', 'eu', 'me', 'meu', 'minha', 'favor',
        'quero', 'queria', 'preciso', 'ver', 'abrir', 'abra', 'achar', 'ache', 'procurar', 'procure', 'buscar', 'busque', 'mostrar', 'mostre',
        'iniciar', 'inicie', 'marcar', 'marque', 'fazer', 'faca', 'criar', 'crie'];

    /** Nome do grupo dito na frase: "associado João" procura por João e mostra os associados primeiro */
    private const GRUPOS = [
        'associados' => ['associado', 'associada', 'associados'],
        'documentos' => ['documento', 'documentos'],
        'processos' => ['processo', 'processos', 'protocolo'],
        'casos' => ['caso', 'casos'],
        'reunioes' => ['reuniao', 'reunioes'],
    ];

    public function __construct(private ProtocoloService $protocolo, private CasoService $casos, private ReuniaoService $reunioes)
    {
    }

    private static function simples(string $p): string
    {
        return mb_strtolower(Str::ascii($p));
    }

    /** Palavras que valem para procurar; os nomes dos grupos só ficam se não sobrar mais nada */
    public static function palavras(string $texto): Collection
    {
        $uteis = collect(preg_split('/[^\p{L}\p{N}\/]+/u', $texto, -1, PREG_SPLIT_NO_EMPTY))
            ->filter(fn ($p) => mb_strlen($p) >= 2 && !in_array(self::simples($p), self::VAZIAS, true))->unique()->values();
        $semGrupo = $uteis->reject(fn ($p) => in_array(self::simples($p), array_merge(...array_values(self::GRUPOS)), true))->values();

        return ($semGrupo->isNotEmpty() ? $semGrupo : $uteis)->take(8);
    }

    /** Resultado para a tela: [['grupo' => ..., 'itens' => [['titulo', 'detalhe', 'link'], ...]], ...] */
    public function painel(User $u, string $texto): array
    {
        $palavras = self::palavras($texto);
        $numeros = preg_replace('/\D/', '', $texto);
        if (strlen($numeros) === 11 && !preg_match('/\p{L}/u', $texto)) {
            $palavras = collect([$numeros]); // CPF digitado com pontos
        }
        // Uma ou duas letras trariam quase tudo
        if ($palavras->isEmpty() || $palavras->max(fn ($p) => mb_strlen($p)) < 3) {
            return [];
        }

        $grupos = [
            'associados' => ['Associados', fn () => $this->associados($u, $palavras)],
            'processos' => ['Processos do Protocolo', fn () => $this->processos($u, $palavras)],
            'documentos' => ['Documentos do Protocolo', fn () => $this->listaDocumentos($u, $palavras)],
            'casos' => ['Casos do Jurídico', fn () => $this->listaCasos($u, $palavras)],
            'reunioes' => ['Reuniões por vídeo', fn () => $this->listaReunioes($u, $palavras)],
        ];
        $ditas = collect(preg_split('/[^\p{L}]+/u', $texto, -1, PREG_SPLIT_NO_EMPTY))->map(fn ($p) => self::simples($p));

        return collect($grupos)->sortBy(fn ($g, $k) => $ditas->intersect(self::GRUPOS[$k])->isEmpty())
            ->map(fn ($g) => ['grupo' => $g[0], 'itens' => $g[1]()->values()->all()])
            ->filter(fn ($g) => $g['itens'] !== [])->values()->all();
    }

    private function associados(User $u, Collection $palavras): Collection
    {
        if (!$u->hasAnyRole(self::VEEM_ASSOCIADOS)) {
            return collect();
        }
        // O escopo da regional vale aqui (quem é de uma regional só vê a sua)
        $q = Associado::query()->with('regional');
        foreach ($palavras as $p) {
            $q->where(fn ($q) => $q->where('nome', 'like', "%{$p}%")->orWhere('matricula', 'like', "%{$p}%")
                ->when(preg_match('/^\d{11}$/', $p), fn ($q) => $q->orWhereIn('cpf', [$p, CpfHelper::formatar($p)])));
        }

        return $q->orderBy('nome')->limit(self::POR_GRUPO)->get()->map(fn ($a) => ['titulo' => $a->nome,
            'detalhe' => collect([$a->graduacao, $a->matricula ? "mat. {$a->matricula}" : null, Opcoes::rotulo('situacao_militar', $a->situacao_militar),
                $a->regional?->nome ?? 'Sede', $a->desfiliado_em ? 'desfiliado' : null])->filter()->join(' · '),
            'link' => route('associado.show', $a->id)]);
    }

    private function processos(User $u, Collection $palavras): Collection
    {
        if (!$u->hasAnyRole(self::VEEM_PROTOCOLO)) {
            return collect();
        }
        $q = $this->protocolo->visiveis($u)->with('tipo');
        foreach ($palavras as $p) {
            $q->where(fn ($q) => self::noProcesso($q, $p));
        }

        return $q->latest('id')->limit(self::POR_GRUPO)->get()->map(fn ($p) => ['titulo' => "{$p->numero} – {$p->assunto}",
            'detalhe' => collect([$p->tipo?->nome, $p->nomeInteressado(), $p->statusDescricao()])->filter()->join(' · '), 'link' => route('protocolo.show', $p)]);
    }

    private static function noProcesso(Builder $q, string $p): Builder
    {
        return $q->where('assunto', 'like', "%{$p}%")->orWhere('numero', 'like', "%{$p}%")->orWhere('interessado_nome', 'like', "%{$p}%")
            ->orWhereHas('interessado', fn ($a) => $a->withoutGlobalScopes()->where('nome', 'like', "%{$p}%"));
    }

    /**
     * Documentos em que todas as palavras combinam com o título, o tipo, o número ou o processo. Cancelados ficam fora.
     * $semSigilosos: no conector (Claude), nada de processo sigiloso sai do sistema.
     */
    public function documentos(User $u, Collection $palavras, bool $semSigilosos = false): Builder
    {
        $tipos = ProtocoloTipoDocumento::pluck('nome', 'chave');
        $q = ProtocoloDocumento::query()->with('processo')->whereNull('cancelado_em')
            ->whereIn('processo_id', $this->protocolo->visiveis($u)->when($semSigilosos, fn ($q) => $q->where('nivel_acesso', '!=', 'sigiloso'))->select('id'));
        foreach ($palavras as $p) {
            $doTipo = mb_strlen($p) >= 3 ? $tipos->filter(fn ($nome) => str_contains(self::simples($nome), self::simples($p)))->keys() : collect();
            $q->where(fn ($q) => $q->where('titulo', 'like', "%{$p}%")->orWhereIn('especie', $doTipo)
                ->when(preg_match('/^\d{7}$/', $p), fn ($q) => $q->orWhere('id', (int) $p))
                ->orWhereHas('processo', fn ($pr) => $pr->where(fn ($pr) => self::noProcesso($pr, $p))));
        }

        return $q->latest('id');
    }

    private function listaDocumentos(User $u, Collection $palavras): Collection
    {
        if (!$u->hasAnyRole(self::VEEM_PROTOCOLO)) {
            return collect();
        }

        return $this->documentos($u, $palavras)->limit(self::POR_GRUPO)->get()->map(fn ($d) => ['titulo' => $d->titulo,
            'detalhe' => collect([$d->tipoExternoDescricao() ?? $d->especieDescricao(), $d->statusDescricao(), "processo {$d->processo->numero}", $d->created_at?->format('d/m/Y')])->filter()->join(' · '),
            'link' => route('protocolo.documentos.show', $d)]);
    }

    private function listaCasos(User $u, Collection $palavras): Collection
    {
        if (!$u->hasAnyRole(self::VEEM_JURIDICO) || !$this->casos->ehEquipe($u)) {
            return collect();
        }
        $q = $this->casos->visiveis($u);
        foreach ($palavras as $p) {
            $q->where(fn ($q) => $q->where('numero', 'like', "%{$p}%")->orWhere('titulo', 'like', "%{$p}%")->orWhere('numero_processo', 'like', "%{$p}%")
                ->orWhereHas('associados', fn ($a) => $a->withoutGlobalScopes()->where('nome', 'like', "%{$p}%")));
        }

        return $q->latest('id')->limit(self::POR_GRUPO)->get()->map(fn ($c) => ['titulo' => "{$c->numero} – {$c->titulo}",
            'detalhe' => collect([$c->etapaDescricao(), $c->sigiloso ? 'sigiloso' : null])->filter()->join(' · '), 'link' => route('juridico.casos.show', $c)]);
    }

    private function listaReunioes(User $u, Collection $palavras): Collection
    {
        $q = $this->reunioes->visiveis($u);
        foreach ($palavras as $p) {
            $q->where('titulo', 'like', "%{$p}%");
        }

        return $q->orderByDesc('inicio_previsto')->limit(self::POR_GRUPO)->get()->map(fn ($r) => ['titulo' => $r->titulo,
            'detalhe' => collect([$r->inicio_previsto?->format('d/m/Y H:i'), \App\Models\Reuniao\Reuniao::STATUS[$r->status][0] ?? null])->filter()->join(' · '),
            'link' => route('reunioes.show', $r)]);
    }
}
