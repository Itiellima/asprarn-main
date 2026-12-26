<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use App\Models\Associado;
use App\Models\Atendimento;
use Carbon\Carbon;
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
        // A equipe do jurídico (advogado, estagiário, secretaria jurídica) entra no painel do Jurídico.
        $priority = ['presidente', 'presidente_deliberativo', 'admin', 'moderador', 'financeiro', 'conselho_fiscal',
            'coordenador_juridico', 'advogado', 'estagiario', 'secretaria_juridica', 'contador', 'conveniado', 'membro_setor', 'comissao_eleitoral', 'comissao', 'associado'];

        // Pega a role com maior prioridade
        $role = collect($priority)->first(fn($r) => in_array($r, $userRoles));

        if (!$role) {
            abort(403, 'Acesso negado.');
        }

        return match ($role) {
            'presidente', 'presidente_deliberativo', 'admin', 'moderador' => $this->adminDashboard($user),
            'financeiro' => redirect()->route('financeiro.index'),
            'conselho_fiscal' => redirect()->route('prestacoes.index'),
            'coordenador_juridico', 'advogado', 'estagiario', 'secretaria_juridica' => redirect()->route('juridico.painel'),
            'contador' => redirect()->route('contador.index'),
            'conveniado' => redirect()->route('conveniado.index'),
            'membro_setor', 'comissao' => redirect()->route('protocolo.index'),
            'comissao_eleitoral' => redirect()->route('votacao.gestao.index'),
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

        // Agrupa por mês no PHP (MONTH() só existe no MySQL; os testes usam SQLite)
        $associadosPorMes = DB::table('associados')
            ->whereYear('created_at', $ano)
            ->pluck('created_at')
            ->countBy(fn ($data) => Carbon::parse($data)->month);

        $labelsMes = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 
                      'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];

        $dadosMes = [];

        for ($i = 1; $i <= 12; $i++) {
            $dadosMes[] = $associadosPorMes[$i] ?? 0;
        }


        return view("dashboard.admin", compact('user', 'totalAssociados', 'situacoes', 'dadosMes', 'labelsMes', 'ano'));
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
        // Processos do Jurídico (unificação): o associado vê a etapa e só os andamentos marcados como visíveis para ele
        $processos = $associado->casosJuridicos()
            ->with(['tipo:id,nome', 'movimentos', 'andamentos' => fn ($q) => $q->where('visivel_associado', true)->latest('created_at')])
            ->when($user->ocultar_processos_arquivados, fn ($q) => $q->where('etapa', '!=', 'encerrado'))
            ->orderByRaw("CASE WHEN etapa = 'encerrado' THEN 1 ELSE 0 END")->orderByDesc('jur_casos.created_at')
            ->get();
        $situacoes = $associado->situacoes()->orderBy('nome')->get();
        $historicoSituacoes = $associado->historicoSituacoes()->orderByDesc('data_inicio')->get();

        // Atendimentos com advogado (dele e dos dependentes). O resumo é escondido no model ($hidden)
        // e o card não usa: é informação só da diretoria.
        $atendimentosProximos = $associado->atendimentos()
            ->with('advogado:id,nome')
            ->where('status', Atendimento::ABERTO)
            ->where('data_hora', '>=', now()->subMinutes(Atendimento::DURACAO_MINUTOS))
            ->orderBy('data_hora')
            ->get();

        $atendimentosAnteriores = $associado->atendimentos()
            ->with('advogado:id,nome')
            ->whereNotIn('id', $atendimentosProximos->pluck('id'))
            ->orderByDesc('data_hora')
            ->limit(5)
            ->get();

        return view('dashboard.associado', compact(
            'user', 'associado', 'pagamentos', 'processos', 'situacoes', 'historicoSituacoes',
            'atendimentosProximos', 'atendimentosAnteriores'
        ));
    }
}
