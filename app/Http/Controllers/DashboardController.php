<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use App\Models\Associado;
use App\Models\Eleicao;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{

    public function index()
    {
        // Usuario conectado
        $user = Auth::user();

        if (!$user) {
            abort(403, 'Usuario não autenticado.');
        }

        // Roles do usuário
        $userRoles = $user->roles->pluck('name')->toArray();

        // Prioridade de roles: só escolhe a tela inicial, não muda o que cada um pode acessar.
        // Financeiro vem antes de associado: quem trabalha no financeiro e também é associado
        // entra direto no trabalho e chega aos próprios dados pelo menu.
        $priority = ['admin', 'moderador', 'financeiro', 'associado'];

        // Pega a role com maior prioridade
        $role = collect($priority)->first(fn($r) => in_array($r, $userRoles));

        if (!$role) {
            abort(403, 'Acesso negado.');
        }

        return match ($role) {
            'admin', 'moderador' => $this->adminDashboard($user),
            'financeiro' => redirect()->route('financeiro.index'),
            'associado' => $this->associadoDashboard($user),
            default => abort(403, 'Acesso negado.'),
        };
    }


    private function adminDashboard($user)
    {
        $totalAssociados = Associado::count();

        $situacoes = DB::table('situacoes')
            ->select('situacoes.id', 'situacoes.nome', DB::raw('COUNT(associado_situacao.associado_id) as total'))
            ->leftJoin('associado_situacao', 'situacoes.id', '=', 'associado_situacao.situacao_id')
            ->groupBy('situacoes.id', 'situacoes.nome')
            ->get();


        $ano = now()->year;

        $associadosPorMes = DB::table('associados')
            ->selectRaw('MONTH(created_at) as mes, COUNT(*) as total')
            ->whereYear('created_at', $ano)
            ->groupBy('mes')
            ->orderBy('mes')
            ->pluck('total', 'mes');

        $labelsMes = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 
                      'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];

        $dadosMes = [];

        for ($i = 1; $i <= 12; $i++) {
            $dadosMes[] = $associadosPorMes[$i] ?? 0;
        }


        $eleicoes = $this->eleicoesDoUsuario($user);

        return view("dashboard.admin", compact('user', 'totalAssociados', 'situacoes', 'dadosMes', 'labelsMes', 'ano', 'eleicoes'));
    }

    private function associadoDashboard($user)
    {
        $associado = $user->associado;
        if (!$associado) {
            abort(403, 'Acesso negado.');
        }

        $pagamentos = $associado->pagamentos()
            ->orderBy('data_pagamento', 'desc')
            ->paginate(10);

        // Só os dados do próprio associado logado (não há id na URL para trocar)
        $acoesJudiciais = $associado->acoesJudiciais()->orderByDesc('data_inicio')->get();
        $situacoes = $associado->situacoes()->orderBy('nome')->get();
        $historicoSituacoes = $associado->historicoSituacoes()->orderByDesc('data_inicio')->get();

        $eleicoes = $this->eleicoesDoUsuario($user);

        return view('dashboard.associado', compact(
            'user', 'associado', 'pagamentos', 'acoesJudiciais', 'situacoes', 'historicoSituacoes', 'eleicoes'
        ));
    }

    /**
     * Eleições em que o usuário é eleitor: abertas, e apuradas ou canceladas há até 30 dias.
     * Vale também para admin ou moderador que é associado.
     */
    private function eleicoesDoUsuario($user)
    {
        if (!$user->associado_id) {
            return collect();
        }

        return Eleicao::doEleitor($user->associado_id)
            ->where(fn ($q) => $q->where('status', Eleicao::ABERTA)
                ->orWhere(fn ($q) => $q->where('status', Eleicao::APURADA)->where('apurada_em', '>=', now()->subDays(30)))
                ->orWhere(fn ($q) => $q->where('status', Eleicao::CANCELADA)->where('cancelada_em', '>=', now()->subDays(30))))
            ->with(['eleitores' => fn ($q) => $q->where('associado_id', $user->associado_id)])
            ->orderBy('fim')
            ->get();
    }
}
