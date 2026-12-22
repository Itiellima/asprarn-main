<?php

namespace App\Services\Financeiro;

use App\Models\Auditoria;
use App\Models\PrestacaoAjuste;
use App\Models\PrestacaoAssinatura;
use App\Models\PrestacaoContas;
use App\Models\PrestacaoEsclarecimento;
use App\Models\User;
use App\Services\AuditoriaService;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Prestação de contas mensal ao Conselho Fiscal, pelas regras do Estatuto da ASPRA PM/RN.
 *
 * 1. Tesouraria prepara o mês (fotografia dos números + código) e envia assinando com a senha.
 *    O mês fica travado no financeiro. Prazo do parecer: 10 dias (art. 42, "b").
 * 2. Votam os membros efetivos (secretário, efetivos e suplente convocado); o presidente do
 *    Conselho só vota no empate (art. 44). Maioria simples decide.
 * 3. O parecer precisa ser ratificado pela maioria dos membros efetivos (art. 41, §5º): 3 de 4.
 *    Se a votação da maioria ainda não somar 3 efetivos, o presidente do Conselho ratifica.
 * 4. Reprovado: prazo de pelo menos 15 dias para regularizar (art. 42, "c"); a tesouraria reabre.
 * 5. Ajuste em mês fechado: o tesoureiro ou o presidente da ASPRA libera, com motivo; tudo o que mudar
 *    fica na auditoria; ao encerrar, se os números mudaram, a prestação volta para nova análise.
 */
class PrestacaoContasService
{
    public function __construct(
        private RelatorioFinanceiroService $relatorios,
        private AuditoriaService $auditoria,
    ) {
    }

    // ------------------------------------------------------------------ tesouraria

    public function preparar(Carbon $competencia, User $usuario, ?string $nota = null): PrestacaoContas
    {
        $mes = $competencia->copy()->startOfMonth();

        if ($mes->greaterThan(now()->startOfMonth())) {
            throw new DomainException('Não é possível preparar a prestação de um mês que ainda não começou.');
        }

        $existente = PrestacaoContas::whereDate('competencia', $mes->toDateString())->first();
        if ($existente && !$existente->rascunho()) {
            throw new DomainException("A prestação de {$existente->competenciaDescricao()} já foi enviada ao Conselho Fiscal.");
        }

        $dados = $this->fotografia($mes) + ['competencia' => $mes->toDateString(), 'preparado_por' => $usuario->id];

        if ($nota !== null) {
            $dados['nota_tesouraria'] = $nota;
        }

        if ($existente) {
            $existente->update($dados);

            return $existente;
        }

        return PrestacaoContas::create($dados);
    }

    /**
     * Assina a apresentação do balancete. Estatuto, art. 34, "q": Presidente Executivo e Diretor Financeiro
     * apresentam juntos. A primeira assinatura trava o mês; a segunda envia ao Conselho Fiscal.
     * Retorna true quando a prestação foi para o Conselho.
     */
    public function enviar(PrestacaoContas $prestacao, User $usuario, string $senha): bool
    {
        if (!$prestacao->rascunho() && !$prestacao->aguardandoCoassinatura()) {
            throw new DomainException('Esta prestação já foi enviada ao Conselho Fiscal.');
        }

        $papel = $this->papelDeEnvio($prestacao, $usuario);
        $this->conferirSenha($usuario, $senha);
        $votantes = $this->exigirConselhoMontado();

        if ($prestacao->rascunho()) {
            $this->exigirCoassinante($papel);
            $prestacao = $this->preparar($prestacao->competencia, $usuario);

            DB::transaction(function () use ($prestacao, $usuario, $papel) {
                $prestacao->forceFill(['status' => PrestacaoContas::AGUARDANDO_COASSINATURA])->save();
                $this->registrarAssinatura($prestacao, $usuario, $papel);
            });

            return false;
        }

        if ($this->divergente($prestacao) && !$prestacao->ajusteAberto()) {
            DB::transaction(function () use ($prestacao) {
                $prestacao->assinaturas()->whereNull('invalidada_em')->update(['invalidada_em' => now()]);
                $prestacao->forceFill(['status' => PrestacaoContas::RASCUNHO])->save();
            });

            throw new DomainException('Os números mudaram depois da primeira assinatura. A prestação voltou para preparação: confira e assinem de novo.');
        }

        if ($prestacao->ajusteAberto()) {
            throw new DomainException('Há um ajuste aberto neste mês. Encerre o ajuste antes de assinar.');
        }

        DB::transaction(function () use ($prestacao, $usuario, $papel, $votantes) {
            $this->registrarAssinatura($prestacao, $usuario, $papel);
            $this->colocarEmAnalise($prestacao, $usuario, $votantes);
        });

        return true;
    }

    /** Qual assinatura de apresentação este usuário pode dar nesta prestação */
    private function papelDeEnvio(PrestacaoContas $prestacao, User $usuario): string
    {
        $pendentes = $prestacao->rascunho() ? array_keys(PrestacaoContas::ASSINATURAS_ENVIO) : $prestacao->assinaturasEnvioPendentes();

        if ($prestacao->aguardandoCoassinatura() && $prestacao->assinaturasValidas()->where('user_id', $usuario->id)->exists()) {
            throw new DomainException('Você já assinou. A segunda assinatura tem de ser de outra pessoa (Presidente Executivo e Diretor Financeiro).');
        }

        foreach ($pendentes as $papel) {
            if ($usuario->hasRole(PrestacaoContas::ASSINATURAS_ENVIO[$papel]['perfil'])) {
                return $papel;
            }
        }

        $faltam = collect($pendentes)->map(fn ($p) => PrestacaoContas::ASSINATURAS_ENVIO[$p]['nome'])->join(' e ');

        throw new DomainException("Esta assinatura cabe ao {$faltam} (Estatuto, art. 34, \"q\").");
    }

    private function exigirCoassinante(string $papel): void
    {
        $outro = collect(PrestacaoContas::ASSINATURAS_ENVIO)->except($papel)->first();

        if (User::role($outro['perfil'])->count() === 0) {
            throw new DomainException("Nenhum usuário tem o perfil \"{$outro['perfil']}\" para a segunda assinatura ({$outro['nome']}). Cadastre-o em Controle de Acesso.");
        }
    }

    public function responder(PrestacaoEsclarecimento $esclarecimento, User $usuario, string $resposta): void
    {
        if ($esclarecimento->respondido_em) {
            throw new DomainException('Esta pergunta já foi respondida.');
        }

        $esclarecimento->forceFill(['resposta' => $resposta, 'respondido_por' => $usuario->id, 'respondido_em' => now()])->save();
    }

    /** Volta para preparação depois de reprovada (regularização); as assinaturas ficam guardadas como invalidadas */
    public function reabrir(PrestacaoContas $prestacao, User $usuario, string $motivo): void
    {
        if ($prestacao->status !== PrestacaoContas::REPROVADA) {
            throw new DomainException('Só é possível reabrir uma prestação reprovada. Para corrigir um mês em análise ou aprovado, use "Liberar ajuste".');
        }

        DB::transaction(function () use ($prestacao, $usuario, $motivo) {
            $prestacao->assinaturas()->whereNull('invalidada_em')->update(['invalidada_em' => now()]);
            $prestacao->forceFill([
                'status' => PrestacaoContas::RASCUNHO,
                'enviado_em' => null,
                'enviado_por' => null,
                'prazo_parecer' => null,
                'concluido_em' => null,
                'nota_tesouraria' => $this->anotar($prestacao, "Reaberta para regularização em " . now()->format('d/m/Y H:i') . " por {$usuario->name}: {$motivo}"),
            ])->save();
        });
    }

    // ------------------------------------------------------------------ ajuste em mês fechado

    /** Tesoureiro (financeiro) ou presidente da ASPRA libera a correção de um mês já enviado */
    public function liberarAjuste(PrestacaoContas $prestacao, User $usuario, string $motivo): PrestacaoAjuste
    {
        if (!$usuario->hasAnyRole(['financeiro', 'presidente', 'presidente_deliberativo'])) {
            throw new DomainException('Somente o tesoureiro (perfil financeiro) ou o presidente podem liberar ajuste em mês fechado.');
        }

        if (!in_array($prestacao->status, PrestacaoContas::TRAVADAS, true)) {
            throw new DomainException('Este mês não está fechado: os lançamentos já podem ser alterados normalmente.');
        }

        if ($prestacao->ajusteAberto()) {
            throw new DomainException('Já existe um ajuste aberto para este mês.');
        }

        $ajuste = $prestacao->ajustes()->create([
            'motivo' => $motivo,
            'liberado_por' => $usuario->id,
            'liberado_por_nome' => $usuario->name,
            'liberado_em' => now(),
        ]);

        $this->auditoria->registrar('ajuste_liberado', [
            'recurso_tipo' => 'PrestacaoContas',
            'recurso_id' => $prestacao->id,
            'recurso_descricao' => $prestacao->descricaoAuditoria(),
            'depois' => ['motivo' => $motivo],
        ], $usuario);

        return $ajuste;
    }

    /**
     * Encerra o ajuste e trava o mês de novo. Se os números mudaram, a prestação é atualizada,
     * as assinaturas anteriores ficam invalidadas e ela volta para análise do Conselho,
     * assinada por quem encerrou.
     */
    public function encerrarAjuste(PrestacaoContas $prestacao, User $usuario, string $senha): bool
    {
        $ajuste = $prestacao->ajusteAberto();
        if (!$ajuste) {
            throw new DomainException('Não há ajuste aberto para este mês.');
        }

        if (!$usuario->hasAnyRole(['financeiro', 'presidente', 'presidente_deliberativo'])) {
            throw new DomainException('Somente o tesoureiro ou o presidente podem encerrar o ajuste.');
        }

        $this->conferirSenha($usuario, $senha);
        $mudou = $this->divergente($prestacao);

        DB::transaction(function () use ($prestacao, $usuario, $ajuste, $mudou) {
            $ajuste->forceFill(['encerrado_por' => $usuario->id, 'encerrado_em' => now(), 'alterou_numeros' => $mudou])->save();

            if ($mudou) {
                $prestacao->assinaturas()->whereNull('invalidada_em')->update(['invalidada_em' => now()]);
                $prestacao->forceFill($this->fotografia($prestacao->competencia->copy()->startOfMonth()) + [
                    'nota_tesouraria' => $this->anotar($prestacao, 'Ajustada em ' . now()->format('d/m/Y H:i')
                        . " (liberado por {$ajuste->liberado_por_nome}): {$ajuste->motivo}"),
                    'concluido_em' => null,
                    'prazo_regularizacao' => null,
                ])->save();

                // Números novos: precisam de novo as duas assinaturas da apresentação (art. 34, "q")
                $prestacao->forceFill([
                    'status' => PrestacaoContas::AGUARDANDO_COASSINATURA,
                    'enviado_em' => null,
                    'prazo_parecer' => null,
                ])->save();
                // Quem encerrou assina, se for Presidente Executivo ou Diretor Financeiro; o Presidente do
                // Conselho Deliberativo só com esse perfil não assina a apresentação (art. 34, "q")
                try {
                    $this->registrarAssinatura($prestacao, $usuario, $this->papelDeEnvio($prestacao->fresh(), $usuario));
                } catch (DomainException) {
                    $prestacao->forceFill(['status' => PrestacaoContas::RASCUNHO])->save();
                }
            }

            $this->auditoria->registrar('ajuste_encerrado', [
                'recurso_tipo' => 'PrestacaoContas',
                'recurso_id' => $prestacao->id,
                'recurso_descricao' => $prestacao->descricaoAuditoria() . ($mudou ? ' – números alterados, aguarda a 2ª assinatura e volta ao Conselho' : ' – sem alteração nos números'),
                'depois' => ['motivo' => $ajuste->motivo],
            ], $usuario);
        });

        return $mudou;
    }

    /** O que foi alterado no financeiro durante cada ajuste (vem da auditoria) */
    public function alteracoesDoAjuste(PrestacaoAjuste $ajuste): Collection
    {
        return Auditoria::query()
            ->whereIn('recurso_tipo', ['FinanceiroLancamento', 'Pagamento'])
            ->where('created_at', '>=', $ajuste->liberado_em)
            ->when($ajuste->encerrado_em, fn ($q) => $q->where('created_at', '<=', $ajuste->encerrado_em))
            ->orderBy('created_at')
            ->get();
    }

    // ------------------------------------------------------------------ Conselho Fiscal

    public function perguntar(PrestacaoContas $prestacao, User $conselheiro, string $pergunta): PrestacaoEsclarecimento
    {
        if (!$conselheiro->hasRole('conselho_fiscal')) {
            throw new DomainException('Somente membros do Conselho Fiscal podem fazer isto.');
        }

        if (!$prestacao->emAnalise()) {
            throw new DomainException('Só é possível pedir esclarecimentos enquanto a prestação está em análise.');
        }

        return $prestacao->esclarecimentos()->create(['perguntado_por' => $conselheiro->id, 'pergunta' => $pergunta]);
    }

    /** Voto de membro efetivo (secretário, efetivo ou suplente convocado) */
    public function votar(PrestacaoContas $prestacao, User $conselheiro, string $voto, ?string $parecer, string $senha): void
    {
        if (!$conselheiro->votaNoConselho()) {
            throw new DomainException($conselheiro->presideConselho()
                ? 'O presidente do Conselho Fiscal só vota em caso de empate (Estatuto, art. 44) ou para ratificar o parecer.'
                : 'Votam os membros efetivos do Conselho Fiscal e o suplente convocado. Confira seu cargo no Conselho com o administrador.');
        }

        $this->exigirPodeVotar($prestacao, $conselheiro, $voto, $parecer);

        if ($prestacao->assinaturasValidas()->where('user_id', $conselheiro->id)->where('papel', 'conselheiro')->exists()) {
            throw new DomainException('Você já votou nesta prestação.');
        }

        $pendentes = $prestacao->esclarecimentos()->whereNull('respondido_em')->where('perguntado_por', $conselheiro->id)->count();
        if ($pendentes > 0) {
            throw new DomainException("Você tem {$pendentes} pergunta(s) ainda sem resposta da tesouraria.");
        }

        $this->conferirSenha($conselheiro, $senha);

        DB::transaction(function () use ($prestacao, $conselheiro, $voto, $parecer) {
            $this->registrarAssinatura($prestacao, $conselheiro, 'conselheiro', $voto, $parecer);
            $this->concluirSePossivel($prestacao->fresh());
        });
    }

    /**
     * Presidente do Conselho Fiscal: desempata (art. 44) ou ratifica o parecer da maioria
     * quando faltar efetivo para somar a maioria exigida (art. 41, §5º).
     */
    public function votarPresidenteConselho(PrestacaoContas $prestacao, User $presidente, string $voto, ?string $parecer, string $senha): void
    {
        if (!$presidente->presideConselho()) {
            throw new DomainException('Somente o presidente do Conselho Fiscal.');
        }

        $this->exigirPodeVotar($prestacao, $presidente, $voto, $parecer);

        if ($prestacao->assinaturasValidas()->where('papel', 'presidente_cf')->exists()) {
            throw new DomainException('O presidente do Conselho já se manifestou nesta prestação.');
        }

        $situacao = $this->apuracao($prestacao);

        if ($situacao['votos'] === 0) {
            throw new DomainException('O presidente do Conselho se manifesta depois dos votos dos membros efetivos.');
        }

        if (!$situacao['empate'] && $this->lado($voto) !== $situacao['vencedor']) {
            throw new DomainException('Sem empate, o presidente do Conselho não vota contra a maioria (Estatuto, art. 44): ele só ratifica o parecer.');
        }

        if (!$situacao['empate'] && $situacao['concordantes'] >= PrestacaoContas::MAIORIA_EFETIVOS) {
            throw new DomainException('O parecer já tem a maioria dos membros efetivos.');
        }

        if ($situacao['empate'] && $situacao['faltam_votar'] > 0) {
            throw new DomainException("Ainda faltam {$situacao['faltam_votar']} membro(s) votar antes do desempate.");
        }

        $this->conferirSenha($presidente, $senha);

        DB::transaction(function () use ($prestacao, $presidente, $voto, $parecer) {
            $this->registrarAssinatura($prestacao, $presidente, 'presidente_cf', $voto, $parecer);
            $this->concluirSePossivel($prestacao->fresh());
        });
    }

    /** O presidente da ASPRA dá ciência da prestação concluída */
    public function cienciaPresidente(PrestacaoContas $prestacao, User $presidente, string $senha): void
    {
        if (!$presidente->hasRole('presidente')) {
            throw new DomainException('Somente o presidente dá ciência.');
        }

        if (!$prestacao->concluida()) {
            throw new DomainException('A ciência do presidente vem depois do parecer do Conselho Fiscal.');
        }

        if ($prestacao->assinaturasValidas()->where('papel', 'presidente_ciencia')->exists()) {
            throw new DomainException('O presidente já deu ciência.');
        }

        $this->conferirSenha($presidente, $senha);
        $this->registrarAssinatura($prestacao, $presidente, 'presidente_ciencia');
    }

    /**
     * Situação da votação:
     *  favor/contra (membros efetivos), vencedor, empate, concordantes (com o presidente do Conselho),
     *  faltam_votar e faltam_para_maioria.
     */
    public function apuracao(PrestacaoContas $prestacao): array
    {
        $assinaturas = $prestacao->assinaturasValidas()->get();
        $votos = $assinaturas->where('papel', 'conselheiro');
        $presidenteCf = $assinaturas->firstWhere('papel', 'presidente_cf');

        $favor = $votos->filter(fn ($a) => $this->lado($a->voto) === 'favor')->count();
        $contra = $votos->filter(fn ($a) => $this->lado($a->voto) === 'contra')->count();
        $empate = $votos->isNotEmpty() && $favor === $contra;

        $vencedor = match (true) {
            $favor > $contra => 'favor',
            $contra > $favor => 'contra',
            $presidenteCf !== null => $this->lado($presidenteCf->voto),
            default => null,
        };

        $concordantes = $vencedor === null ? 0
            : ($vencedor === 'favor' ? $favor : $contra) + ($presidenteCf && $this->lado($presidenteCf->voto) === $vencedor ? 1 : 0);

        return [
            'votos' => $votos->count(),
            'favor' => $favor,
            'contra' => $contra,
            'empate' => $empate,
            'vencedor' => $vencedor,
            'concordantes' => $concordantes,
            'faltam_votar' => max($prestacao->qtd_conselheiros - $votos->count(), 0),
            'faltam_para_maioria' => max(PrestacaoContas::MAIORIA_EFETIVOS - $concordantes, 0),
            'presidente_cf' => $presidenteCf,
            'ressalvas' => $assinaturas->contains(fn ($a) => $a->voto === 'aprovo_ressalvas'),
        ];
    }

    // ------------------------------------------------------------------ consultas

    /** O mês da data está travado? (prestação enviada/aprovada e sem ajuste liberado) */
    public function mesTravado($data): bool
    {
        if (!$data) {
            return false;
        }

        $prestacao = PrestacaoContas::whereDate('competencia', Carbon::parse($data)->startOfMonth()->toDateString())
            ->whereIn('status', PrestacaoContas::TRAVADAS)
            ->first();

        return $prestacao !== null && $prestacao->ajusteAberto() === null;
    }

    /** Os números de hoje diferem da fotografia enviada? */
    public function divergente(PrestacaoContas $prestacao): bool
    {
        if ($prestacao->rascunho()) {
            return false;
        }

        $mes = $prestacao->competencia->copy()->startOfMonth();
        $atual = $this->relatorios->resumo($mes, $mes->copy()->endOfMonth());
        $enviado = $prestacao->resumo;

        // Pendências futuras mudam naturalmente; o que importa é o realizado do mês
        unset($atual['pendentes_ate_o_fim'], $enviado['pendentes_ate_o_fim']);

        return $this->relatorios->hash($atual) !== $this->relatorios->hash($enviado);
    }

    /** Membros que votam: secretário, efetivos e suplente convocado */
    public function votantes(): Collection
    {
        return User::role('conselho_fiscal')->whereIn('conselho_cargo', ['secretario', 'efetivo', 'suplente_convocado'])->orderBy('name')->get();
    }

    // ------------------------------------------------------------------ apoio

    private function fotografia(Carbon $mes): array
    {
        $resumo = $this->relatorios->resumo($mes, $mes->copy()->endOfMonth());

        return [
            'resumo' => $resumo,
            'hash_resumo' => $this->relatorios->hash($resumo),
            'saldo_inicial' => $resumo['saldo_inicial'],
            'receitas' => $resumo['receitas'],
            'despesas' => $resumo['despesas'],
            'saldo_final' => $resumo['saldo_final'],
        ];
    }

    private function colocarEmAnalise(PrestacaoContas $prestacao, User $usuario, Collection $votantes): void
    {
        $prestacao->forceFill([
            'status' => PrestacaoContas::EM_ANALISE,
            'qtd_conselheiros' => $votantes->count(),
            'enviado_por' => $usuario->id,
            'enviado_em' => now(),
            'prazo_parecer' => now()->addDays(PrestacaoContas::PRAZO_PARECER_DIAS)->toDateString(),
        ])->save();
    }

    private function exigirConselhoMontado(): Collection
    {
        if (User::role('conselho_fiscal')->count() === 0) {
            throw new DomainException('Nenhum usuário tem o perfil "conselho_fiscal". Cadastre os conselheiros em Controle de Acesso antes de enviar.');
        }

        $votantes = $this->votantes();
        if ($votantes->isEmpty()) {
            throw new DomainException('Defina o cargo de cada conselheiro (secretário, membro efetivo, suplente) em Controle de Acesso: sem membros efetivos ninguém pode votar.');
        }

        return $votantes;
    }

    private function exigirPodeVotar(PrestacaoContas $prestacao, User $usuario, string $voto, ?string $parecer): void
    {
        if (!$prestacao->emAnalise()) {
            throw new DomainException('Esta prestação não está em análise.');
        }

        if ($prestacao->ajusteAberto()) {
            throw new DomainException('A tesouraria está fazendo um ajuste neste mês. Aguarde o encerramento para votar.');
        }

        if (!array_key_exists($voto, PrestacaoContas::VOTOS)) {
            throw new DomainException('Voto inválido.');
        }

        if ($voto !== 'aprovo' && blank($parecer)) {
            throw new DomainException('Escreva o parecer explicando as ressalvas ou a reprovação.');
        }

        // Os números mudaram depois do envio sem passar por um ajuste liberado?
        if ($this->divergente($prestacao)) {
            throw new DomainException('Os lançamentos deste mês foram alterados depois do envio. A tesouraria precisa liberar e encerrar um ajuste para reenviar.');
        }
    }

    private function concluirSePossivel(PrestacaoContas $prestacao): void
    {
        $a = $this->apuracao($prestacao);

        if ($a['vencedor'] === null || $a['concordantes'] < PrestacaoContas::MAIORIA_EFETIVOS) {
            return; // falta voto, desempate ou ratificação
        }

        $status = match (true) {
            $a['vencedor'] === 'contra' => PrestacaoContas::REPROVADA,
            $a['ressalvas'] => PrestacaoContas::APROVADA_RESSALVAS,
            default => PrestacaoContas::APROVADA,
        };

        $prestacao->forceFill([
            'status' => $status,
            'concluido_em' => now(),
            'prazo_regularizacao' => $status === PrestacaoContas::REPROVADA
                ? now()->addDays(PrestacaoContas::PRAZO_REGULARIZACAO_DIAS)->toDateString() : null,
        ])->save();
    }

    private function lado(?string $voto): ?string
    {
        return match ($voto) {
            'aprovo', 'aprovo_ressalvas' => 'favor',
            'reprovo' => 'contra',
            default => null,
        };
    }

    private function registrarAssinatura(PrestacaoContas $prestacao, User $usuario, string $papel, ?string $voto = null, ?string $parecer = null): PrestacaoAssinatura
    {
        $request = request();

        $assinatura = PrestacaoAssinatura::create([
            'prestacao_id' => $prestacao->id,
            'user_id' => $usuario->id,
            'nome' => $usuario->name,
            'papel' => $papel,
            'voto' => $voto,
            'parecer' => $parecer,
            'hash_resumo' => $prestacao->hash_resumo,
            'codigo' => $this->novoCodigo(),
            'ip' => $request?->ip(),
            'user_agent' => mb_substr((string) $request?->userAgent(), 0, 500) ?: null,
            'assinado_em' => now(),
        ]);

        $this->auditoria->registrar('assinou', [
            'recurso_tipo' => 'PrestacaoContas',
            'recurso_id' => $prestacao->id,
            'recurso_descricao' => $prestacao->descricaoAuditoria() . " ({$assinatura->papelDescricao()}" . ($voto ? ': ' . $assinatura->votoDescricao() : '') . ')',
            'depois' => ['codigo' => $assinatura->codigo, 'hash' => $prestacao->hash_resumo],
        ], $usuario);

        return $assinatura;
    }

    private function anotar(PrestacaoContas $prestacao, string $texto): string
    {
        return trim(($prestacao->nota_tesouraria ? $prestacao->nota_tesouraria . "\n\n" : '') . $texto);
    }

    private function novoCodigo(): string
    {
        do {
            $codigo = strtoupper(Str::random(4) . '-' . Str::random(4));
        } while (PrestacaoAssinatura::where('codigo', $codigo)->exists());

        return $codigo;
    }

    private function conferirSenha(User $usuario, string $senha): void
    {
        if (!Hash::check($senha, $usuario->password)) {
            throw new DomainException('Senha incorreta. A assinatura não foi registrada.');
        }
    }
}
