<?php

namespace App\Services\Votacao;

use App\Models\Associado;
use App\Models\DiretoriaMembro;
use App\Models\User;
use App\Models\Votacao\Cedula;
use App\Models\Votacao\Eleitor;
use App\Models\Votacao\Opcao;
use App\Models\Votacao\Pleito;
use App\Models\Votacao\Voto;
use App\Services\AuditoriaService;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Regras da Votação ASPRA.
 *
 * Fases: preparação → zerésima (trava tudo) → abertura no horário → encerramento → apuração.
 * Sigilo: a folha de votação (vot_eleitores) registra só que a pessoa votou e em que dia;
 * o voto (vot_votos) não tem eleitor, hora nem ordem (chave aleatória).
 * Quem vota (Estatuto): associado efetivo (categoria), não desfiliado e quite (mensalidades pagas).
 * Desempate nas eleições (Estatuto, art. 76, § 6º): o associado mais antigo; persistindo, o mais idoso.
 */
class VotacaoService
{
    /** Letras e números sem os que confundem (0/O, 1/I/L) */
    private const ALFABETO = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const FORA = [
        'nao_efetivo' => 'não efetivos (benemérito, honorário ou aluno)',
        'desfiliado' => 'desfiliados',
        'nao_quite' => 'não quites',
        'sem_regional' => 'de regional sem cédula',
    ];

    public function __construct(private AuditoriaService $auditoria)
    {
    }

    // ================================================================= preparação

    public function criar(User $u, array $dados): Pleito
    {
        $this->validarDatas($dados['inicio'], $dados['fim']);

        $pergunta = $dados['pergunta'] ?? null;
        unset($dados['pergunta']);

        return DB::transaction(function () use ($u, $dados, $pergunta) {
            $p = Pleito::create($dados + ['criado_por' => $u->id]);

            // Deliberação e consulta já nascem com a pergunta e as respostas Sim / Não
            if ($p->porPergunta()) {
                $c = $p->cedulas()->create(['titulo' => $pergunta ?: $p->titulo]);
                $c->opcoes()->create(['nome' => 'Sim', 'ordem' => 1]);
                $c->opcoes()->create(['nome' => 'Não', 'ordem' => 2]);
            } elseif ($p->tipo === 'eleicao') {
                $p->cedulas()->create(['titulo' => 'Diretoria Executiva e Conselho Fiscal']);
            }

            return $p;
        });
    }

    public function atualizar(User $u, Pleito $p, array $dados): void
    {
        $this->exigirEditavel($p);
        $this->validarDatas($dados['inicio'], $dados['fim']);
        unset($dados['tipo'], $dados['pergunta']);
        $p->update($dados);
    }

    public function salvarCedula(Pleito $p, array $dados, ?Cedula $c = null): Cedula
    {
        $this->exigirEditavel($p);
        if ($p->tipo === 'regional' && empty($dados['regional_id'])) {
            throw new DomainException('Na eleição das regionais, cada cédula precisa dizer de qual regional é.');
        }
        if ($p->tipo !== 'regional') {
            $dados['regional_id'] = null;
        } elseif ($p->cedulas()->where('regional_id', $dados['regional_id'])->when($c, fn ($q) => $q->whereKeyNot($c->id))->exists()) {
            throw new DomainException('Esta regional já tem cédula nesta votação.');
        }

        return $c ? tap($c)->update($dados) : $p->cedulas()->create($dados);
    }

    public function excluirCedula(Cedula $c): void
    {
        $this->exigirEditavel($c->pleito);
        if ($c->pleito->tipo !== 'regional') {
            throw new DomainException($c->pleito->porPergunta() ? 'A pergunta não pode ser excluída; altere o texto.' : 'A cédula da eleição não pode ser excluída.');
        }
        $c->delete();
    }

    public function salvarOpcao(Cedula $c, array $dados, ?Opcao $o = null): Opcao
    {
        $this->exigirEditavel($c->pleito);

        return $o ? tap($o)->update($dados) : $c->opcoes()->create($dados);
    }

    public function excluirOpcao(Opcao $o): void
    {
        $this->exigirEditavel($o->cedula->pleito);
        if ($o->cedula->pleito->porPergunta()) {
            throw new DomainException('As respostas Sim e Não não podem ser excluídas.');
        }
        $o->delete();
    }

    /**
     * Monta a folha de votação (colégio eleitoral).
     * Eleição e consulta: associados efetivos, não desfiliados e (se exigido) quites.
     * Regionais: os mesmos, cada um na cédula da sua regional (quem é de regional sem cédula fica de fora).
     * Deliberação: os membros ativos da diretoria/conselho.
     * As inclusões manuais da Comissão (com motivo) são mantidas.
     *
     * @return array{incluidos: int, manuais: int, fora: array<string, int>}
     */
    public function montarColegio(User $u, Pleito $p): array
    {
        $this->exigirEditavel($p);
        $cedulas = $p->cedulas()->get();
        if ($cedulas->isEmpty()) {
            throw new DomainException('Cadastre a cédula antes de montar a folha de votação.');
        }

        $fora = array_fill_keys(array_keys(self::FORA), 0);
        $manuais = $p->eleitores()->whereNotNull('incluido_motivo')->pluck('associado_id')->flip();
        $linhas = [];

        if ($p->tipo === 'deliberacao') {
            if (!$p->diretoria) {
                throw new DomainException('Escolha a diretoria ou o conselho que vai deliberar.');
            }
            $membros = DiretoriaMembro::where('diretoria_id', $p->diretoria_id)->where('ativo', true)->pluck('associado_id')->unique();
            $ativos = Associado::withoutGlobalScope('regional')->whereIn('id', $membros)->whereNull('desfiliado_em')->pluck('id');
            $fora['desfiliado'] = $membros->count() - $ativos->count();
            foreach ($ativos as $id) {
                $linhas[] = ['associado_id' => $id, 'cedula_id' => $cedulas->first()->id];
            }
        } else {
            $quites = $this->quites($p);
            $porRegional = $cedulas->keyBy('regional_id');
            Associado::withoutGlobalScope('regional')->select('id', 'categoria', 'desfiliado_em', 'regional_id')->orderBy('id')
                ->chunk(1000, function ($lote) use ($p, $cedulas, $porRegional, $quites, &$fora, &$linhas) {
                    foreach ($lote as $a) {
                        if ($a->desfiliado_em) { $fora['desfiliado']++; continue; }
                        if (!in_array($a->categoria ?? 'efetivo', \App\Support\Opcoes::comMarca('categoria_associado', 'vota'), true)) { $fora['nao_efetivo']++; continue; }
                        if ($quites !== null && !isset($quites[$a->id])) { $fora['nao_quite']++; continue; }
                        $cedula = $p->tipo === 'regional' ? $porRegional->get($a->regional_id) : $cedulas->first();
                        if (!$cedula) { $fora['sem_regional']++; continue; }
                        $linhas[] = ['associado_id' => $a->id, 'cedula_id' => $cedula->id];
                    }
                });
        }

        $linhas = array_values(array_filter($linhas, fn ($l) => !isset($manuais[$l['associado_id']])));

        DB::transaction(function () use ($p, $linhas) {
            $p->eleitores()->whereNull('incluido_motivo')->delete();
            foreach (array_chunk($linhas, 500) as $lote) {
                Eleitor::insert(array_map(fn ($l) => $l + ['pleito_id' => $p->id], $lote));
            }
        });

        $total = count($linhas) + $manuais->count();
        $this->auditoria->registrar('alterado', ['recurso_tipo' => 'Pleito', 'recurso_id' => $p->id,
            'recurso_descricao' => "Folha de votação montada: {$p->titulo} ({$total} eleitores)"], $u);

        return ['incluidos' => $total, 'manuais' => $manuais->count(), 'fora' => $fora];
    }

    /**
     * Ids dos associados quites (mensalidade paga em todos os meses exigidos), ou null se a votação não exige.
     *
     * @return array<int, true>|null
     */
    public function quites(Pleito $p): ?array
    {
        if (!$p->exige_quite) {
            return null;
        }
        $meses = $p->mesesQuite();
        if (!$meses) {
            throw new DomainException('Informe o mês de referência da adimplência (até que mês as mensalidades precisam estar pagas).');
        }

        $exigidos = array_map(fn ($m) => substr($m, 0, 7), $meses);
        $pagos = [];
        DB::table('pagamentos')->where('tipo', 'mensalidade')->where('status', 'pago')->whereNotNull('associado_id')
            ->whereBetween('mes_referencia', [$meses[0], Carbon::parse(end($meses))->endOfMonth()->toDateString()])
            ->orderBy('id')->select('associado_id', 'mes_referencia')
            ->chunk(5000, function ($lote) use (&$pagos) {
                foreach ($lote as $l) {
                    $pagos[$l->associado_id][substr((string) $l->mes_referencia, 0, 7)] = true;
                }
            });

        $quites = [];
        foreach ($pagos as $id => $mesesPagos) {
            if (count(array_intersect_key(array_flip($exigidos), $mesesPagos)) === count($exigidos)) {
                $quites[$id] = true;
            }
        }

        return $quites;
    }

    /** A Comissão inclui um associado fora da regra automática (ex.: filiado há poucos meses), com motivo */
    public function incluirEleitor(User $u, Pleito $p, Associado $a, string $motivo): Eleitor
    {
        $this->exigirEditavel($p);
        if ($a->desfiliado_em) {
            throw new DomainException("{$a->nome} está desfiliado(a) e não pode votar.");
        }
        if ($p->eleitores()->where('associado_id', $a->id)->exists()) {
            throw new DomainException("{$a->nome} já está na folha de votação.");
        }
        $cedula = $p->tipo === 'regional' ? $p->cedulas()->where('regional_id', $a->regional_id)->first() : $p->cedulas()->first();
        if (!$cedula) {
            throw new DomainException($p->tipo === 'regional' ? "A regional de {$a->nome} não tem cédula nesta votação." : 'Cadastre a cédula antes.');
        }

        $e = $p->eleitores()->create(['associado_id' => $a->id, 'cedula_id' => $cedula->id, 'incluido_motivo' => $motivo, 'incluido_por' => $u->id]);
        $this->auditoria->registrar('alterado', ['recurso_tipo' => 'Pleito', 'recurso_id' => $p->id,
            'recurso_descricao' => "Incluiu {$a->descricaoAuditoria()} na folha de votação de {$p->titulo}. Motivo: {$motivo}"], $u);

        return $e;
    }

    public function retirarEleitor(User $u, Pleito $p, Eleitor $e): void
    {
        $this->exigirEditavel($p);
        abort_unless($e->pleito_id === $p->id, 404);
        $e->delete();
        $this->auditoria->registrar('alterado', ['recurso_tipo' => 'Pleito', 'recurso_id' => $p->id,
            'recurso_descricao' => "Retirou {$e->associado?->descricaoAuditoria()} da folha de votação de {$p->titulo}"], $u);
    }

    /**
     * Códigos de acesso para quem não entra pela área do associado (sem senha, sem celular...).
     * O código só existe na resposta deste método; no banco fica só o resumo (HMAC).
     *
     * @param  int[]|null  $associados  só estes (ex.: quem perdeu o código); null = todos que ainda não têm
     * @return Collection<int, array{eleitor: Eleitor, codigo: string}>
     */
    public function gerarCodigos(User $u, Pleito $p, ?array $associados = null): Collection
    {
        if ($p->cancelado_em || in_array($p->situacao(), ['encerrada', 'apurada'], true)) {
            throw new DomainException('Votação encerrada: não há mais códigos a gerar.');
        }
        $q = $p->eleitores()->with('associado.contato')->whereNull('votou_em');
        $associados === null ? $q->whereNull('codigo_hash') : $q->whereIn('associado_id', $associados);

        $saida = $q->get()->map(function (Eleitor $e) {
            $codigo = $this->novoCodigo();
            $e->update(['codigo_hash' => $this->resumo($codigo), 'codigo_gerado_em' => now()]);

            return ['eleitor' => $e, 'codigo' => $codigo];
        });

        $this->auditoria->registrar('alterado', ['recurso_tipo' => 'Pleito', 'recurso_id' => $p->id,
            'recurso_descricao' => "Gerou {$saida->count()} código(s) de acesso: {$p->titulo}"], $u);

        return $saida;
    }

    /** Zerésima: confere tudo, registra que não há votos e trava a votação para alterações */
    public function emitirZeresima(User $u, Pleito $p): void
    {
        $this->exigirEditavel($p);
        $p->load('cedulas.opcoes');
        if ($p->fim->isPast()) {
            throw new DomainException('O horário de encerramento já passou. Ajuste as datas.');
        }
        foreach ($p->cedulas as $c) {
            if ($c->opcoes->isEmpty()) {
                throw new DomainException("A cédula \"{$c->titulo}\" não tem chapa, candidato ou resposta.");
            }
        }
        if (!$p->eleitores()->exists()) {
            throw new DomainException('Monte a folha de votação antes da zerésima.');
        }
        if ($p->votos()->exists()) {
            throw new DomainException('Há votos registrados: a zerésima não pode ser emitida.');
        }

        $p->update(['zeresima_em' => now(), 'zeresima_hash' => $this->retrato($p)]);
        $this->auditoria->registrar('alterado', ['recurso_tipo' => 'Pleito', 'recurso_id' => $p->id, 'recurso_descricao' => "Zerésima emitida: {$p->titulo}"], $u);
    }

    // ================================================================= votação

    /** Entrada com CPF + código; devolve a linha da folha de votação */
    public function entrar(string $cpf, string $codigo): ?Eleitor
    {
        if (strlen(preg_replace('/\D/', '', $cpf)) !== 11) {
            return null;
        }

        return Eleitor::with('pleito', 'associado')
            ->whereHas('associado', fn ($q) => $q->doCpf($cpf))
            ->where('codigo_hash', $this->resumo($codigo))
            ->whereHas('pleito', fn ($q) => $q->whereNull('cancelado_em')->whereNotNull('zeresima_em'))
            ->first();
    }

    /**
     * Registra o voto. $escolha = id da opção, "branco" ou "nulo".
     *
     * @return string comprovante (não revela o voto)
     */
    public function votar(Eleitor $eleitor, int|string $escolha): string
    {
        return DB::transaction(function () use ($eleitor, $escolha) {
            /** @var Eleitor $e */
            $e = Eleitor::whereKey($eleitor->id)->lockForUpdate()->firstOrFail();
            $p = Pleito::whereKey($e->pleito_id)->lockForUpdate()->firstOrFail();

            if ($p->situacao() !== 'aberta') {
                throw new DomainException($p->situacao() === 'aguardando' ? 'A votação ainda não começou.' : 'A votação não está aberta.');
            }
            if ($e->votou_em) {
                throw new DomainException('Seu voto já foi registrado nesta votação.');
            }

            $opcaoId = null;
            $especial = null;
            if ($escolha === 'branco' && $p->permite_branco) {
                $especial = 'branco';
            } elseif ($escolha === 'nulo' && $p->permite_nulo && !$p->porPergunta()) {
                $especial = 'nulo';
            } else {
                $opcao = is_int($escolha) ? Opcao::where('cedula_id', $e->cedula_id)->whereKey($escolha)->first() : null;
                if (!$opcao) {
                    throw new DomainException('Opção inválida.');
                }
                $opcaoId = $opcao->id;
            }

            $id = (string) Str::uuid();
            Voto::create([
                'id' => $id, 'pleito_id' => $p->id, 'cedula_id' => $e->cedula_id, 'opcao_id' => $opcaoId, 'especial' => $especial,
                'hash' => $this->selo($id, $p->id, $e->cedula_id, $opcaoId, $especial),
            ]);

            if ($p->voto_aberto) {
                DB::table('vot_votos_nominais')->insert(['pleito_id' => $p->id, 'associado_id' => $e->associado_id, 'opcao_id' => $opcaoId, 'especial' => $especial, 'created_at' => now()]);
            }

            $comprovante = $this->novoComprovante();
            // só o dia, para a hora do comparecimento não permitir ligar eleitor e voto
            $e->update(['votou_em' => now()->startOfDay(), 'comprovante' => $comprovante]);

            return $comprovante;
        });
    }

    // ================================================================= encerramento e apuração

    public function encerrar(User $u, Pleito $p): void
    {
        if ($p->situacao() === 'aberta' && $p->eleitores()->whereNull('votou_em')->exists()) {
            throw new DomainException('Ainda está no horário e há eleitores que não votaram. A votação encerra sozinha no horário marcado.');
        }
        if (!in_array($p->situacao(), ['aberta', 'encerrada'], true) || $p->encerrado_em) {
            throw new DomainException('Esta votação não pode ser encerrada agora.');
        }
        $p->update(['encerrado_em' => now()]);
        $this->auditoria->registrar('alterado', ['recurso_tipo' => 'Pleito', 'recurso_id' => $p->id, 'recurso_descricao' => "Votação encerrada: {$p->titulo}"], $u);
    }

    public function apurar(User $u, Pleito $p): array
    {
        if ($p->situacao() !== 'encerrada') {
            throw new DomainException('A apuração só acontece depois do encerramento.');
        }
        if ($p->zeresima_hash !== $this->retrato($p)) {
            throw new DomainException('A configuração da votação mudou depois da zerésima. Apuração bloqueada: comunique a Comissão Eleitoral.');
        }

        $p->load('cedulas.opcoes.associado', 'cedulas.regional');
        $resultado = ['cedulas' => [], 'aptos' => $p->eleitores()->count(), 'votantes' => $p->eleitores()->whereNotNull('votou_em')->count()];

        foreach ($p->cedulas as $c) {
            $votos = Voto::where('pleito_id', $p->id)->where('cedula_id', $c->id)->get();
            foreach ($votos as $v) {
                if (!hash_equals($v->hash, $this->selo($v->id, $p->id, $c->id, $v->opcao_id, $v->especial))) {
                    throw new DomainException('Um voto foi alterado fora do sistema. Apuração bloqueada.');
                }
            }
            $votantes = $p->eleitores()->where('cedula_id', $c->id)->whereNotNull('votou_em')->count();
            if ($votos->count() !== $votantes) {
                throw new DomainException("Na cédula \"{$c->titulo}\", o número de votos ({$votos->count()}) não bate com o de eleitores que votaram ({$votantes}). Apuração bloqueada.");
            }

            $linhas = $c->opcoes->map(fn (Opcao $o) => [
                'opcao_id' => $o->id, 'numero' => $o->numero, 'nome' => $o->nome, 'detalhes' => $o->detalhes,
                'votos' => $votos->where('opcao_id', $o->id)->count(),
                'filiacao' => $o->associado?->dt_inclusao?->toDateString(), 'nascimento' => $o->associado?->dt_nasc?->toDateString(),
            ])->values()->all();

            [$vencedor, $criterio] = $this->vencedor($p, $linhas);

            $resultado['cedulas'][] = [
                'cedula_id' => $c->id, 'titulo' => $c->titulo, 'regional' => $c->regional?->nome,
                'aptos' => $p->eleitores()->where('cedula_id', $c->id)->count(),
                'linhas' => collect($linhas)->sortByDesc('votos')->values()->all(),
                'branco' => $votos->where('especial', 'branco')->count(),
                'nulo' => $votos->where('especial', 'nulo')->count(),
                'total' => $votos->count(),
                'vencedor' => $vencedor, 'criterio' => $criterio,
            ];
        }

        $p->update(['apurado_em' => now(), 'resultado' => $resultado]);
        $this->auditoria->registrar('alterado', ['recurso_tipo' => 'Pleito', 'recurso_id' => $p->id, 'recurso_descricao' => "Votação apurada: {$p->titulo}"], $u);

        return $resultado;
    }

    public function cancelar(User $u, Pleito $p, string $motivo): void
    {
        if ($p->apurado_em || $p->cancelado_em) {
            throw new DomainException('Esta votação não pode mais ser cancelada.');
        }
        $p->update(['cancelado_em' => now(), 'cancelado_motivo' => $motivo]);
        $this->auditoria->registrar('alterado', ['recurso_tipo' => 'Pleito', 'recurso_id' => $p->id, 'recurso_descricao' => "Votação cancelada: {$p->titulo}. Motivo: {$motivo}"], $u);
    }

    /** Nas votações abertas (deliberações nominais), quem votou em quê, para a ata */
    public function votosNominais(Pleito $p): Collection
    {
        if (!$p->voto_aberto || !$p->apurado_em) {
            return collect();
        }

        return DB::table('vot_votos_nominais as n')->join('associados as a', 'a.id', '=', 'n.associado_id')
            ->leftJoin('vot_opcoes as o', 'o.id', '=', 'n.opcao_id')->where('n.pleito_id', $p->id)
            ->orderBy('a.nome')->get(['a.nome', 'o.nome as opcao', 'n.especial']);
    }

    // ================================================================= apoio

    /** @return array{0: ?array, 1: ?string} [vencedor, critério de desempate] */
    private function vencedor(Pleito $p, array $linhas): array
    {
        $max = collect($linhas)->max('votos');
        if (!$max) {
            return [null, null];
        }
        $empatados = collect($linhas)->where('votos', $max)->values();
        if ($empatados->count() === 1) {
            return [$empatados[0], null];
        }
        if ($p->porPergunta()) {
            return [null, 'Empate: nenhuma resposta teve maioria.'];
        }

        // Estatuto: o mais antigo como associado; persistindo, o mais idoso
        $comDados = $empatados->filter(fn ($l) => $l['filiacao']);
        if ($comDados->count() === $empatados->count()) {
            $maisAntigo = $comDados->min('filiacao');
            $antigos = $comDados->where('filiacao', $maisAntigo)->values();
            if ($antigos->count() === 1) {
                return [$antigos[0], 'Empate decidido pelo associado mais antigo (Estatuto, art. 76, § 6º).'];
            }
            if ($antigos->every(fn ($l) => $l['nascimento'])) {
                $idoso = $antigos->sortBy('nascimento')->values();
                if ($idoso[0]['nascimento'] !== $idoso[1]['nascimento']) {
                    return [$idoso[0], 'Empate decidido pelo mais idoso, persistindo o empate na antiguidade (Estatuto, art. 76, § 6º).'];
                }
            }
        }

        return [null, 'Empate: falta a data de filiação ou de nascimento do candidato/cabeça de chapa para aplicar o desempate do Estatuto. Cabe à Comissão Eleitoral decidir.'];
    }

    /** Resumo do que a zerésima travou: cédulas, opções e folha de votação */
    public function retrato(Pleito $p): string
    {
        $cedulas = Cedula::with('opcoes')->where('pleito_id', $p->id)->orderBy('id')->get()
            ->map(fn ($c) => [$c->id, $c->titulo, $c->regional_id, $c->opcoes->sortBy('id')->map(fn ($o) => [$o->id, $o->numero, $o->nome])->values()->all()])->all();
        $eleitores = Eleitor::where('pleito_id', $p->id)->orderBy('associado_id')->get(['associado_id', 'cedula_id'])->map(fn ($e) => [$e->associado_id, $e->cedula_id])->all();

        $base = Pleito::findOrFail($p->id);

        return hash('sha256', json_encode([$base->id, $base->tipo, (bool) $base->voto_aberto, (bool) $base->permite_branco, (bool) $base->permite_nulo, $cedulas, $eleitores]));
    }

    /** Selo do voto com a APP_KEY: NUNCA troque a APP_KEY entre a zerésima e a apuração */
    private function selo(string $id, int $pleito, int $cedula, ?int $opcao, ?string $especial): string
    {
        return hash_hmac('sha256', implode('|', [$id, $pleito, $cedula, $opcao ?? '-', $especial ?? '-']), (string) config('app.key'));
    }

    private function resumo(string $codigo): string
    {
        $limpo = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $codigo));

        return hash_hmac('sha256', 'codigo-votacao|' . $limpo, (string) config('app.key'));
    }

    private function novoCodigo(): string
    {
        $c = '';
        for ($i = 0; $i < 8; $i++) {
            $c .= self::ALFABETO[random_int(0, strlen(self::ALFABETO) - 1)];
        }

        return substr($c, 0, 4) . '-' . substr($c, 4);
    }

    private function novoComprovante(): string
    {
        do {
            $c = '';
            for ($i = 0; $i < 12; $i++) {
                $c .= self::ALFABETO[random_int(0, strlen(self::ALFABETO) - 1)];
            }
            $c = implode('-', str_split($c, 4));
        } while (Eleitor::where('comprovante', $c)->exists());

        return $c;
    }

    private function exigirEditavel(Pleito $p): void
    {
        if (!$p->editavel()) {
            throw new DomainException($p->cancelado_em ? 'Votação cancelada.' : 'Depois da zerésima, a votação não pode mais ser alterada.');
        }
    }

    private function validarDatas($inicio, $fim): void
    {
        if (Carbon::parse($fim)->lte(Carbon::parse($inicio))) {
            throw new DomainException('O encerramento precisa ser depois da abertura.');
        }
    }
}
