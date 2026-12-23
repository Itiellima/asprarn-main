{{-- Menu da gestão da Votação ASPRA: vai no topo das telas da Comissão Eleitoral (abaixo do menu geral) --}}
<style>
    details.acao { border: 1px solid #dee2e6; border-radius: .375rem; padding: .5rem .75rem; margin-bottom: .5rem; background: #fff; }
    details.acao summary { cursor: pointer; font-weight: 600; }
    details.acao[open] summary { margin-bottom: .5rem; }
    /* O cabeçalho do site pinta todo .nav-link de branco (layouts/header): aqui o menu é azul no fundo claro */
    .nav-votacao .nav-link { color: #0a499c; }
    .nav-votacao .nav-link:hover { background: rgba(10, 73, 156, .08); }
    .nav-votacao .nav-link.active { color: #fff; background: #0a499c; }
    .nav-votacao .nav-link.disabled { color: #212529; }
</style>
@include('dashboard.layouts.nav-dashboard')

<div class="container mb-3">
    <ul class="nav nav-pills nav-votacao flex-wrap gap-1 border-bottom pb-2">
        <li class="nav-item"><span class="nav-link disabled fw-semibold text-dark ps-0"><i class="bi bi-check2-square me-1"></i> Votação</span></li>
        <li class="nav-item"><a class="nav-link {{ request()->routeIs('votacao.gestao.index', 'votacao.gestao.show', 'votacao.gestao.edit', 'votacao.gestao.create') ? 'active' : '' }}" href="{{ route('votacao.gestao.index') }}">Votações</a></li>
        @if (auth()->user()->associado_id)
            <li class="nav-item"><a class="nav-link" href="{{ route('votacao.lista') }}">Votar (área do associado)</a></li>
        @endif
    </ul>

    @if (session('aviso'))
        <div class="alert alert-warning mt-3 mb-0">{{ session('aviso') }}</div>
    @endif
</div>
