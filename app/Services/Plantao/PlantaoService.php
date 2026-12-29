<?php

namespace App\Services\Plantao;

use App\Models\Associado;
use App\Models\Juridico\Caso as CasoJuridico;
use App\Models\Juridico\TipoCaso;
use App\Models\Plantao\Caso;
use App\Models\Plantao\Escala;
use App\Models\ProtocoloProcesso;
use App\Models\ProtocoloTipo;
use App\Models\ProtocoloUnidade;
use App\Models\User;
use App\Models\Video\Sala;
use App\Services\AuditoriaService;
use App\Services\Protocolo\ProtocoloService;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Plantão: quem está de plantão (escala ou botão), casos atendidos fora do expediente e distribuição manual,
 * depois do plantão, a um advogado (vira caso no Jurídico) ou a um setor (vira processo no Protocolo).
 */
class PlantaoService
{
    /** Expediente da ASPRA: segunda a sexta, das 8h às 16h. Fora disso é plantão. */
    public const ABRE = 8;

    public const FECHA = 16;

    /** Quem entra pelo botão e esquece de sair não fica de plantão para sempre */
    public const HORAS_BOTAO = 24;

    public const PERFIS_EQUIPE = ['presidente', 'presidente_deliberativo', 'admin', 'moderador', 'financeiro', 'conselho_fiscal',
        'coordenador_juridico', 'advogado', 'estagiario', 'secretaria_juridica', 'membro_setor'];

    public function __construct(private AuditoriaService $auditoria, private ProtocoloService $protocolo)
    {
    }

    public function foraDoExpediente(?CarbonInterface $quando = null): bool
    {
        $q = $quando ?? now();

        return $q->isWeekend() || $q->hour < self::ABRE || $q->hour >= self::FECHA || Feriados::nome($q) !== null;
    }

    public function ehEquipe(User $u): bool
    {
        return $u->hasAnyRole(self::PERFIS_EQUIPE);
    }

    /** Monta a escala e distribui: Presidências, Administrador, Coordenação Jurídica e quem é dos setores DADM ou PLANTÃO */
    public function gerencia(User $u): bool
    {
        return $u->hasAnyRole(['presidente', 'presidente_deliberativo', 'admin', 'coordenador_juridico'])
            || $u->unidadesProtocolo()->whereIn('sigla', ['DADM', 'PLANTAO'])->exists();
    }

    public function plantonistasAgora(): Collection
    {
        return Escala::agora()->with('usuario:id,name')->get()->pluck('usuario')->filter()->unique('id')->values();
    }

    /** Aviso ao associado quando não há ninguém de plantão para atender a chamada (null = há plantonista) */
    public function avisoSemPlantonista(): ?string
    {
        if (Escala::agora()->exists()) {
            return null;
        }

        return 'Não há ninguém de plantão agora. ' . ($this->foraDoExpediente()
            ? 'Você pode aguardar, mas o atendimento só começa se alguém da equipe entrar de plantão.'
            : 'A ASPRA está em horário de expediente: para ser atendido, escolha o setor do seu assunto.');
    }

    public function deServico(User $u): bool
    {
        return Escala::agora()->where('user_id', $u->id)->exists();
    }

    /** Acrescenta um dia sem expediente (ou, com $semExpediente = false, tira um feriado da lista) */
    public function ajustarFeriado(User $por, CarbonInterface $dia, string $nome, bool $semExpediente): void
    {
        if (!$this->gerencia($por)) {
            throw new DomainException('Só a Presidência, a Diretoria Administrativa ou a Coordenação Jurídica ajustam os feriados.');
        }
        DB::table('plantao_feriados')->updateOrInsert(['data' => $dia->toDateString()],
            ['nome' => $nome, 'sem_expediente' => $semExpediente, 'criado_por' => $por->id, 'updated_at' => now(), 'created_at' => now()]);
        $this->registrar('plantao_feriado', ($semExpediente ? 'Dia sem expediente incluído: ' : 'ASPRA trabalha em: ') . $dia->format('d/m/Y') . " – {$nome}", $por);
    }

    public function desfazerAjusteFeriado(User $por, string $data): void
    {
        if (!$this->gerencia($por)) {
            throw new DomainException('Sem permissão.');
        }
        DB::table('plantao_feriados')->where('data', $data)->delete();
        $this->registrar('plantao_feriado', "Ajuste de feriado desfeito: {$data}", $por);
    }

    // ---------------------------------------------------------------- escala

    public function escalar(User $por, User $quem, CarbonInterface $inicio, CarbonInterface $fim, ?string $obs): Escala
    {
        if (!$this->gerencia($por)) {
            throw new DomainException('Só a Presidência, a Diretoria Administrativa ou a Coordenação Jurídica montam a escala.');
        }
        if (!$this->ehEquipe($quem)) {
            throw new DomainException("{$quem->name} não é da equipe.");
        }
        if ($fim->lessThanOrEqualTo($inicio)) {
            throw new DomainException('O fim do plantão tem que ser depois do início.');
        }
        $e = Escala::create(['user_id' => $quem->id, 'inicio' => $inicio, 'fim' => $fim, 'origem' => 'escala', 'observacao' => $obs, 'criado_por' => $por->id]);
        $this->registrar('plantao_escala', "Escala do plantão: {$quem->name}, de {$inicio->format('d/m/Y H:i')} a {$fim->format('d/m/Y H:i')}", $por, $e->id);

        return $e;
    }

    /** Qualquer pessoa da equipe assume o plantão pelo botão (escalada ou substituindo) */
    public function entrar(User $u): Escala
    {
        if (!$this->ehEquipe($u)) {
            throw new DomainException('Só a equipe da ASPRA pode ficar de plantão.');
        }
        if ($aberta = Escala::agora()->where('user_id', $u->id)->where('origem', 'botao')->first()) {
            return $aberta;
        }
        $e = Escala::create(['user_id' => $u->id, 'inicio' => now(), 'fim' => now()->addHours(self::HORAS_BOTAO), 'origem' => 'botao', 'criado_por' => $u->id]);
        $this->registrar('plantao_entrou', "{$u->name} entrou de plantão", $u, $e->id);

        return $e;
    }

    public function sair(User $u): void
    {
        $n = Escala::agora()->where('user_id', $u->id)->update(['fim' => now()]);
        if ($n) {
            $this->registrar('plantao_saiu', "{$u->name} saiu do plantão", $u);
        }
    }

    // ---------------------------------------------------------------- casos

    public function registrar(string $evento, string $texto, ?User $u, ?int $id = null, string $tipo = 'PlantaoEscala'): void
    {
        $this->auditoria->registrar($evento, ['recurso_tipo' => $tipo, 'recurso_id' => $id, 'recurso_descricao' => $texto], $u);
    }

    public function novoCaso(?User $atendente, array $d): Caso
    {
        return DB::transaction(function () use ($atendente, $d) {
            $ano = (int) now()->format('Y');
            $seq = (int) Caso::where('ano', $ano)->lockForUpdate()->max('sequencial') + 1;
            $cpf = !empty($d['cpf']) ? preg_replace('/\D/', '', (string) $d['cpf']) : null;
            $associado = $d['associado_id'] ?? ($cpf ? Associado::withoutGlobalScopes()->where('cpf', $cpf)->value('id') : null);
            $c = Caso::create([
                'ano' => $ano, 'sequencial' => $seq, 'numero' => 'PLT-' . str_pad((string) $seq, 6, '0', STR_PAD_LEFT) . '/' . $ano,
                'canal' => $d['canal'], 'associado_id' => $associado, 'nome' => $d['nome'], 'cpf' => $cpf ?: null,
                'telefone' => $d['telefone'] ?? null, 'assunto' => $d['assunto'], 'relato' => $d['relato'] ?? null,
                'providencias' => $d['providencias'] ?? null, 'urgente' => (bool) ($d['urgente'] ?? false),
                'atendido_em' => $d['atendido_em'] ?? now(), 'atendido_por' => $atendente?->id,
                'video_sala_id' => $d['video_sala_id'] ?? null, 'conversa_id' => $d['conversa_id'] ?? null,
            ]);
            $this->registrar('plantao_caso', "Caso de plantão {$c->numero} registrado ({$c->canalNome()}): {$c->assunto}", $atendente, $c->id, 'PlantaoCaso');

            return $c;
        });
    }

    /** Chamada de vídeo do Plantão encerrada: vira caso para distribuir */
    public function casoDaChamada(Sala $s): ?Caso
    {
        if ($s->area !== 'plantao' || $s->status !== 'encerrada' || !$s->iniciada_em || Caso::where('video_sala_id', $s->id)->exists()) {
            return null;
        }
        $a = $s->associado_id ? Associado::withoutGlobalScopes()->find($s->associado_id) : null;

        return $this->novoCaso($s->atendente_id ? User::find($s->atendente_id) : null, [
            'canal' => 'video', 'associado_id' => $a?->id, 'nome' => $a?->nome ?? ($s->usuario?->name ?? 'Associado'),
            'cpf' => $a?->cpf, 'assunto' => $s->assunto ?: 'Atendimento por vídeo no plantão', 'relato' => $s->anotacoes,
            'atendido_em' => $s->iniciada_em, 'video_sala_id' => $s->id,
        ]);
    }

    /** Conversas do setor Plantão do WhatsApp, as únicas que o plantonista pode registrar como caso */
    public function conversasDoPlantao(): \Illuminate\Database\Eloquent\Builder
    {
        return \App\Models\Whatsapp\Conversa::whereIn('fila_id', \App\Models\Whatsapp\Fila::where('nome', 'like', '%lant%')->select('id'));
    }

    /** Conversa do WhatsApp do Plantão vira caso */
    public function casoDaConversa(User $u, \App\Models\Whatsapp\Conversa $c): Caso
    {
        if ($existe = Caso::where('conversa_id', $c->id)->first()) {
            return $existe;
        }
        if (!$this->conversasDoPlantao()->whereKey($c->id)->exists()) {
            throw new DomainException('Esta conversa não é do Plantão.');
        }
        $a = $c->associado_id ? Associado::withoutGlobalScopes()->find($c->associado_id) : null;
        $ultimas = $c->mensagens()->latest('id')->take(15)->get()->reverse()
            ->map(fn ($m) => ($m->direcao === 'entrada' ? 'Contato' : ($m->autor_nome ?: 'ASPRA')) . ' (' . $m->created_at?->format('d/m H:i') . '): ' . mb_substr($m->emTexto(), 0, 400))->implode("\n");

        return $this->novoCaso($c->atendente_id ? User::find($c->atendente_id) : $u, [
            'canal' => 'whatsapp', 'associado_id' => $a?->id, 'nome' => $a?->nome ?? ($c->nome_contato ?: $c->telefone),
            'cpf' => $a?->cpf ?? $c->cpf_contato, 'telefone' => $c->telefone,
            'assunto' => 'Atendimento pelo WhatsApp do Plantão (' . $c->numero . ')', 'relato' => $ultimas ?: null,
            'atendido_em' => $c->assumida_em ?? $c->created_at, 'conversa_id' => $c->id,
        ]);
    }

    /** Distribuição manual: advogado (abre caso no Jurídico) ou setor (abre processo no Protocolo) */
    public function distribuir(User $por, Caso $caso, string $tipo, int $destino, ?string $despacho, ?int $tipoCasoId = null): void
    {
        if (!$this->gerencia($por)) {
            throw new DomainException('Só a Presidência, a Diretoria Administrativa ou a Coordenação Jurídica distribuem os casos do plantão.');
        }
        DB::transaction(function () use ($por, $caso, $tipo, $destino, $despacho, $tipoCasoId) {
            $caso = $this->travarAguardando($caso);
            $texto = $this->resumo($caso) . ($despacho ? "\n\nDespacho da distribuição: {$despacho}" : '');
            if ($tipo === 'advogado') {
                $adv = User::findOrFail($destino);
                if (!$adv->ehAdvogado()) {
                    throw new DomainException("{$adv->name} não tem o perfil de advogado.");
                }
                $tipoCaso = TipoCaso::where('ativo', true)->find($tipoCasoId) ?? TipoCaso::where('ativo', true)->where('categoria', 'consultiva')->first() ?? TipoCaso::where('ativo', true)->firstOrFail();
                $ano = (int) now()->format('Y');
                $seq = (int) CasoJuridico::where('ano', $ano)->lockForUpdate()->max('sequencial') + 1;
                $j = CasoJuridico::create(['ano' => $ano, 'sequencial' => $seq, 'numero' => 'JUR-' . str_pad((string) $seq, 6, '0', STR_PAD_LEFT) . '/' . $ano,
                    'titulo' => mb_substr("Plantão {$caso->numero}: {$caso->assunto}", 0, 250), 'tipo_id' => $tipoCaso->id, 'categoria' => $tipoCaso->categoria,
                    'resumo' => $texto, 'aberto_por' => $por->id]);
                if ($caso->associado_id) {
                    $j->associados()->syncWithoutDetaching([$caso->associado_id => ['papel' => 'assistido']]);
                }
                $j->responsaveis()->sync([$adv->id => ['papel' => 'advogado']]);
                app(\App\Services\Juridico\CasoService::class)->andamento($j, 'abertura', "Caso aberto pela distribuição do plantão ({$caso->numero}) por {$por->name}, para {$adv->name}.", $por, true);
                $caso->update(['status' => 'distribuido', 'destino_tipo' => 'advogado', 'destino_user_id' => $adv->id, 'juridico_caso_id' => $j->id,
                    'despacho' => $despacho, 'distribuido_por' => $por->id, 'distribuido_em' => now()]);
                $para = "advogado(a) {$adv->name} – caso {$j->numero}";
            } else {
                $setor = ProtocoloUnidade::where('ativa', true)->findOrFail($destino);
                $origem = ProtocoloUnidade::where('sigla', 'PLANTAO')->firstOrFail();
                $tipoProc = ProtocoloTipo::where('nome', 'Atendimento de plantão')->first() ?? ProtocoloTipo::where('ativo', true)->firstOrFail();
                $p = $this->protocolo->abrirPeloPlantao($por, $origem, $setor, $tipoProc, [
                    'assunto' => mb_substr("Plantão {$caso->numero}: {$caso->assunto}", 0, 250), 'especificacao' => $texto,
                    'interessado_associado_id' => $caso->associado_id, 'interessado_nome' => $caso->associado_id ? null : $caso->nome,
                ], $despacho);
                $caso->update(['status' => 'distribuido', 'destino_tipo' => 'setor', 'destino_unidade_id' => $setor->id, 'protocolo_processo_id' => $p->id,
                    'despacho' => $despacho, 'distribuido_por' => $por->id, 'distribuido_em' => now()]);
                $para = "setor {$setor->sigla} – processo {$p->numero}";
            }
            $this->registrar('plantao_distribuido', "Caso de plantão {$caso->numero} distribuído para {$para}", $por, $caso->id, 'PlantaoCaso');
        });
    }

    public function arquivar(User $por, Caso $caso, string $motivo): void
    {
        if (!$this->gerencia($por)) {
            throw new DomainException('Não é possível arquivar este caso.');
        }
        DB::transaction(function () use ($por, $caso, $motivo) {
            $caso = $this->travarAguardando($caso);
            $caso->update(['status' => 'arquivado', 'despacho' => $motivo, 'distribuido_por' => $por->id, 'distribuido_em' => now()]);
            $this->registrar('plantao_arquivado', "Caso de plantão {$caso->numero} arquivado sem distribuir: {$motivo}", $por, $caso->id, 'PlantaoCaso');
        });
    }

    /** Relê o caso com trava: dois cliques ao mesmo tempo não abrem dois casos ou processos */
    private function travarAguardando(Caso $caso): Caso
    {
        $atual = Caso::lockForUpdate()->findOrFail($caso->id);
        if ($atual->status !== 'aguardando') {
            throw new DomainException("O caso {$atual->numero} já foi {$atual->status}.");
        }

        return $atual;
    }

    private function resumo(Caso $c): string
    {
        return "Atendimento de plantão {$c->numero} – {$c->canalNome()}, em {$c->atendido_em->format('d/m/Y H:i')}, por " . ($c->atendente?->name ?? '—') . ".\n"
            . "Atendido: {$c->nome}" . ($c->telefone ? " – telefone {$c->telefone}" : '') . ($c->urgente ? ' – URGENTE' : '') . ".\n"
            . "Assunto: {$c->assunto}" . ($c->relato ? "\n\nRelato:\n{$c->relato}" : '') . ($c->providencias ? "\n\nProvidências no plantão:\n{$c->providencias}" : '');
    }
}
