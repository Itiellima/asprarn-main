{{-- Menu do Jurídico: vai no topo de todas as telas do módulo (abaixo do menu geral do sistema) --}}
<style>
    .etapa-col { min-width: 240px; }
    details.acao { border: 1px solid #dee2e6; border-radius: .375rem; padding: .5rem .75rem; margin-bottom: .5rem; background: #fff; }
    details.acao summary { cursor: pointer; font-weight: 600; }
    details.acao[open] summary { margin-bottom: .5rem; }
    /* O cabeçalho do site pinta todo .nav-link de branco (layouts/header): aqui o menu é azul no fundo claro */
    .nav-juridico .nav-link { color: #0a499c; }
    .nav-juridico .nav-link:hover { background: rgba(10, 73, 156, .08); }
    .nav-juridico .nav-link.active, .nav-juridico .show > .nav-link { color: #fff; background: #0a499c; }
    .nav-juridico .nav-link.disabled { color: #212529; }
</style>
@include('dashboard.layouts.nav-dashboard')

<div class="container mb-3">
    <ul class="nav nav-pills nav-juridico flex-wrap gap-1 border-bottom pb-2">
        <li class="nav-item"><span class="nav-link disabled fw-semibold text-dark ps-0"><i class="bi bi-bank2 me-1"></i> Jurídico</span></li>
        @php $equipeJuridica = auth()->user()->ehEquipeJuridica(); @endphp
        @if ($equipeJuridica)
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('juridico.painel') ? 'active' : '' }}" href="{{ route('juridico.painel') }}">Painel</a></li>
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('juridico.casos.*') ? 'active' : '' }}" href="{{ route('juridico.casos.index') }}">Casos</a></li>
        @endif
        <li class="nav-item"><a class="nav-link {{ request()->routeIs('atendimentos.*') ? 'active' : '' }}" href="{{ route('atendimentos.index') }}">Agenda de atendimentos</a></li>
        @if ($equipeJuridica)
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('juridico.associados.*') ? 'active' : '' }}" href="{{ route('juridico.associados.index') }}">Associados</a></li>
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('juridico.modelos.*') ? 'active' : '' }}" href="{{ route('juridico.modelos.index') }}">Modelos de peças</a></li>
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('juridico.publicacoes.*') ? 'active' : '' }}" href="{{ route('juridico.publicacoes.index') }}"><i class="bi bi-megaphone"></i> Jurídico informa</a></li>
            @php $jurUnidade = \Illuminate\Support\Facades\Schema::hasColumn('protocolo_unidades', 'timbre_brasao') ? \App\Models\ProtocoloUnidade::where('sigla', 'JUR')->first() : null; @endphp
            @if ($jurUnidade && auth()->user()->hasAnyRole(['presidente', 'presidente_deliberativo', 'admin', 'coordenador_juridico', 'advogado', 'secretaria_juridica']))
                <li class="nav-item"><a class="nav-link {{ request()->routeIs('protocolo.timbre.*') ? 'active' : '' }}" href="{{ route('protocolo.timbre.edit', $jurUnidade) }}"><i class="bi bi-file-earmark-richtext"></i> Timbre do Jurídico</a></li>
            @endif
        @endif
        <li class="nav-item"><a class="nav-link {{ request()->routeIs('advogados.*') ? 'active' : '' }}" href="{{ route('advogados.index') }}">Advogados da agenda</a></li>
        @if (auth()->user()->coordenaJuridico() && !auth()->user()->hasAnyRole(['presidente', 'admin']))
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('juridico.equipe.*') ? 'active' : '' }}" href="{{ route('juridico.equipe.index') }}"><i class="bi bi-people"></i> Equipe</a></li>
        @endif
        @hasanyrole('presidente|admin')
            <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle {{ request()->routeIs('juridico.tipos.*', 'juridico.equipe.*') ? 'active' : '' }}" href="#" data-bs-toggle="dropdown">Configurar</a>
                <ul class="dropdown-menu">
                    <li><a class="dropdown-item" href="{{ route('juridico.tipos.index') }}">Tipos de caso, triagem e documentos</a></li>
                    <li><a class="dropdown-item" href="{{ route('juridico.equipe.index') }}">Equipe e OAB</a></li>
                </ul>
            </li>
        @endhasanyrole
    </ul>

    {{-- O layout geral já mostra erro, sucesso e validação; o aviso é do jurídico (campos sem dado, etc.) --}}
    @if (session('aviso'))
        <div class="alert alert-warning mt-3 mb-0">{{ session('aviso') }}</div>
    @endif
</div>
