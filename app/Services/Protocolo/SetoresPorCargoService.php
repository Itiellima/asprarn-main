<?php

namespace App\Services\Protocolo;

use App\Models\DiretoriaMembro;
use App\Models\ProtocoloUnidade;
use App\Models\User;
use App\Services\AuditoriaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Acesso que acompanha o cargo: quem ocupa um cargo da Diretoria (mandato em vigor) entra nos setores ligados
 * a esse cargo; quando o mandato acaba ou o cargo muda, sai. Só mexe nos vínculos "por cargo": o que a
 * Presidência marcou à mão no quadro Pessoas × Setores fica como está.
 */
class SetoresPorCargoService
{
    public function __construct(private AuditoriaService $auditoria)
    {
    }

    /** Sincroniza uma pessoa (ou todas, se null). Devolve quantas mudanças fez. */
    public function sincronizar(?User $so = null): int
    {
        if (!Schema::hasColumn('protocolo_unidade_user', 'por_cargo') || !Schema::hasTable('diretoria_membros')) {
            return 0;
        }
        $setoresPorCargo = [];
        foreach (ProtocoloUnidade::where('ativa', true)->whereNotNull('cargos')->get(['id', 'sigla', 'cargos']) as $u) {
            foreach ((array) $u->cargos as $f) {
                $setoresPorCargo[(int) $f][] = $u->id;
            }
        }
        $hoje = now()->toDateString();
        $ativos = DiretoriaMembro::query()->where('ativo', true)
            ->where(fn ($q) => $q->whereNull('fim_mandato')->orWhere('fim_mandato', '>=', $hoje))
            ->where(fn ($q) => $q->whereNull('inicio_mandato')->orWhere('inicio_mandato', '<=', $hoje))
            ->get(['associado_id', 'diretoria_funcoes_id'])->groupBy('associado_id');

        $usuarios = $so ? collect([$so]) : User::query()->whereNotNull('associado_id')
            ->where(fn ($q) => $q->whereIn('associado_id', $ativos->keys())->orWhereIn('id', DB::table('protocolo_unidade_user')->where('por_cargo', true)->pluck('user_id')))->get();
        if (Schema::hasColumn('users', 'cargo_em_outra_conta') === false) {
            $usuarios->each(fn ($u) => $u->setAttribute('cargo_em_outra_conta', false));
        }
        $siglas = ProtocoloUnidade::pluck('sigla', 'id');
        $mudancas = 0;

        foreach ($usuarios as $user) {
            // Conta pessoal de quem tem outra conta para o cargo (ex.: presidente): o cargo não dá setor aqui
            $devidos = $user->cargo_em_outra_conta ? collect()
                : collect($ativos->get($user->associado_id, collect()))->flatMap(fn ($m) => $setoresPorCargo[(int) $m->diretoria_funcoes_id] ?? [])->unique()->values();
            $atuais = DB::table('protocolo_unidade_user')->where('user_id', $user->id)->get(['unidade_id', 'por_cargo']);
            $porCargo = $atuais->where('por_cargo', true)->pluck('unidade_id');
            $manuais = $atuais->where('por_cargo', false)->pluck('unidade_id');

            foreach ($devidos->diff($porCargo)->diff($manuais) as $id) {
                DB::table('protocolo_unidade_user')->insert(['user_id' => $user->id, 'unidade_id' => $id, 'por_cargo' => true]);
                $this->registrar('setor_incluido', $user, "{$user->name} incluído no setor {$siglas[$id]} pelo cargo na Diretoria");
                $mudancas++;
            }
            foreach ($porCargo->diff($devidos) as $id) {
                DB::table('protocolo_unidade_user')->where('user_id', $user->id)->where('unidade_id', $id)->where('por_cargo', true)->delete();
                $this->registrar('setor_removido', $user, "{$user->name} retirado do setor {$siglas[$id]}: fim do mandato ou troca de cargo");
                $mudancas++;
            }

            // Perfil de quem é de setor (diretor, secretário, assessor). Vai também para quem já tem outro perfil
            // (ex.: moderador), porque as telas do setor (loja, avisos, vídeo...) conferem este perfil.
            $temSetor = DB::table('protocolo_unidade_user')->where('user_id', $user->id)->exists();
            // Conta marcada "cargo na outra conta" (ex.: a pessoal do presidente) nunca recebe o perfil sozinha
            if ($temSetor && !$user->hasRole('membro_setor') && !$user->cargo_em_outra_conta) {
                $user->assignRole('membro_setor');
            } elseif (!$temSetor && $user->hasRole('membro_setor')) {
                $user->removeRole('membro_setor');
            }
        }

        return $mudancas;
    }

    private function registrar(string $evento, User $u, string $texto): void
    {
        $this->auditoria->registrar($evento, ['recurso_tipo' => 'User', 'recurso_id' => $u->id, 'recurso_descricao' => $texto], null, false);
    }
}
