<?php

namespace App\Services\Convenios;

use App\Models\Associado;
use App\Models\Cobranca;
use App\Models\ConvenioGuia;
use App\Models\ConvenioServico;
use App\Models\Notificacao;
use App\Models\User;
use App\Services\AuditoriaService;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Convênios: o associado pede a guia (para ele ou um dependente); se o serviço não exige autorização e ele tem direito,
 * a guia sai na hora; se exige, a Diretoria Social (ou a Presidência) autoriza. A empresa conveniada entra com login
 * próprio e só vê as guias dela, pelo código ou pelo CPF do associado, e confirma o atendimento.
 */
class ConvenioService
{
    public function __construct(private AuditoriaService $auditoria)
    {
    }

    /** Por que o associado não tem direito (null = tem) */
    public function semDireito(Associado $a, ConvenioServico $s, bool $dependente): ?string
    {
        if (!$s->ativo || !$s->empresa?->convenio_ativo) {
            return 'Este serviço não está disponível no momento.';
        }
        if ($a->desfiliado_em) {
            return 'Os convênios são para quem está no quadro de associados.';
        }
        if ($dependente && !$s->dependentes) {
            return 'Este serviço é só para o associado titular.';
        }
        if (!empty($s->categorias) && !in_array($a->categoria ?? 'efetivo', $s->categorias, true)) {
            return 'Sua categoria de associado não inclui este serviço.';
        }
        if (!empty($s->planos)) {
            $temPlano = DB::table('associado_plano')->where('associado_id', $a->id)->whereIn('plano_id', $s->planos)
                ->where(fn ($q) => $q->whereNull('ativo')->orWhere('ativo', true))->where(fn ($q) => $q->whereNull('data_fim')->orWhere('data_fim', '>=', now()->toDateString()))->exists();
            if (!$temPlano) {
                return 'Este serviço faz parte de um plano que você não tem.';
            }
        }
        if ($s->exige_em_dia && Cobranca::where('associado_id', $a->id)->where('status', 'pendente')->whereDate('vencimento', '<', now()->subDays(30)->toDateString())->exists()) {
            return 'Há mensalidade em atraso há mais de 30 dias. Regularize em "Minhas cobranças" e peça de novo.';
        }
        if ($s->limite_mes && ConvenioGuia::where('associado_id', $a->id)->where('servico_id', $s->id)->whereIn('status', ['pendente', 'autorizada', 'realizada'])
            ->where('created_at', '>=', now()->startOfMonth())->count() >= $s->limite_mes) {
            return "Você já usou o limite de {$s->limite_mes} guia(s) deste serviço neste mês.";
        }

        return null;
    }

    public function pedir(User $u, Associado $a, ConvenioServico $s, ?string $dependente, ?string $parentesco): ConvenioGuia
    {
        $dependente = trim((string) $dependente);
        if ($motivo = $this->semDireito($a, $s->loadMissing('empresa'), $dependente !== '')) {
            throw new DomainException($motivo);
        }
        $guia = DB::transaction(function () use ($a, $s, $dependente, $parentesco) {
            do {
                $codigo = strtoupper(Str::random(4) . '-' . random_int(1000, 9999));
            } while (ConvenioGuia::where('codigo', $codigo)->exists());

            return ConvenioGuia::create([
                'codigo' => $codigo, 'empresa_id' => $s->empresa_id, 'servico_id' => $s->id, 'associado_id' => $a->id,
                'beneficiario' => $dependente !== '' ? mb_substr($dependente, 0, 150) : $a->nome,
                'parentesco' => $dependente !== '' ? mb_substr(trim((string) $parentesco) ?: 'dependente', 0, 60) : null,
                'status' => $s->exige_autorizacao ? 'pendente' : 'autorizada',
                'validade' => $s->exige_autorizacao ? null : now()->addDays(max(1, $s->validade_dias))->toDateString(),
                'decidido_em' => $s->exige_autorizacao ? null : now(), 'valor' => $s->valor_associado,
            ]);
        });

        return $guia;
    }

    public function podeAutorizar(User $u): bool
    {
        return $u->autorizaSozinho() || ($u->hasAnyRole(['membro_setor', 'moderador', 'financeiro']) && $u->unidadesProtocolo()->where('sigla', 'DSOC')->exists());
    }

    public function decidir(User $u, ConvenioGuia $g, bool $autoriza, ?string $motivo): void
    {
        if (!$this->podeAutorizar($u)) {
            throw new DomainException('Quem autoriza guias de convênio é a Diretoria Social ou a Presidência.');
        }
        if ($g->status !== 'pendente') {
            throw new DomainException('Esta guia já foi decidida.');
        }
        if (!$autoriza && blank($motivo)) {
            throw new DomainException('Ao negar, diga o motivo: o associado vai ver.');
        }
        $g->update(['status' => $autoriza ? 'autorizada' : 'negada', 'decidido_por' => $u->id, 'decidido_em' => now(), 'motivo' => $motivo,
            'validade' => $autoriza ? now()->addDays(max(1, $g->servico->validade_dias))->toDateString() : null]);
        Notificacao::create(['associado_id' => $g->associado_id, 'titulo' => $autoriza ? 'Guia de convênio autorizada' : 'Guia de convênio não autorizada',
            'mensagem' => $autoriza ? "Sua guia {$g->codigo} ({$g->servico->nome} – {$g->empresa->nome}) foi autorizada. Apresente o código na empresa até {$g->validade->format('d/m/Y')}."
                : "Sua guia de {$g->servico->nome} não foi autorizada. Motivo: {$motivo}", 'lida' => false]);
    }

    /** A empresa conveniada procura pelo código da guia ou pelo CPF do associado: só guias DELA */
    public function buscarParaEmpresa(User $u, string $termo)
    {
        $termo = trim($termo);
        $cpf = preg_replace('/\D/', '', $termo);

        return ConvenioGuia::with(['servico', 'associado'])->where('empresa_id', $u->empresa_id)
            ->where(function ($q) use ($termo, $cpf) {
                $q->where('codigo', strtoupper($termo));
                if (strlen($cpf) === 11) {
                    $q->orWhereHas('associado', fn ($a) => $a->withoutGlobalScopes()->whereIn('cpf', [$cpf, vsprintf('%s%s%s.%s%s%s.%s%s%s-%s%s', str_split($cpf))]));
                }
            })->whereIn('status', ['autorizada', 'realizada'])->latest()->limit(20)->get();
    }

    public function confirmar(User $u, ConvenioGuia $g, ?string $profissional, ?string $obs): void
    {
        if ((int) $g->empresa_id !== (int) $u->empresa_id) {
            throw new DomainException('Esta guia não é da sua empresa.');
        }
        if (!$g->valida()) {
            throw new DomainException($g->status === 'realizada' ? 'Esta guia já foi usada.' : 'Esta guia não está autorizada ou venceu.');
        }
        $g->update(['status' => 'realizada', 'realizada_em' => now(), 'realizada_por' => $u->id, 'profissional' => $profissional ? mb_substr($profissional, 0, 150) : null,
            'observacao' => $obs ? mb_substr($obs, 0, 500) : null]);
        $this->auditoria->registrar('alterado', ['recurso_tipo' => 'ConvenioGuia', 'recurso_id' => $g->id,
            'recurso_descricao' => "Atendimento da guia {$g->codigo} confirmado pela empresa {$g->empresa?->nome}"], $u);
    }
}
