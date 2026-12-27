@extends('layouts.main')

@section('title', 'AspraRN - Financeiro')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <style>
        .list-group-item {
            font-weight: bold;
        }
    </style>

    <div class="container-fluid ">

        <div class="row">

            <!-- SIDEBAR -->
            <div class="col-md-3 col-lg-2">

                <div class="border rounded rounded-4 bg-light mb-3">

                    <a href="{{ route('financeiro.index') }}" class="text-decoration-none">
                        <div class="card-header p-3">
                            <strong>Financeiro</strong>
                        </div>
                    </a>

                    <div class="list-group list-group-flush">

                        <a href="{{ route('financeiro.extrato') }}"
                            class="list-group-item list-group-item-action
                            {{ request()->routeIs('financeiro.extrato') ? 'active' : '' }}">
                            Extratos
                        </a>

                        <a href="{{ route('lancamentos.index') }}"
                            class="list-group-item list-group-item-action
                            {{ request()->routeIs('lancamentos*') ? 'active' : '' }}">
                            Lançamentos
                        </a>

                        <a href="{{ route('financeiro.categoria.index') }}"
                            class="list-group-item list-group-item-action
                            {{ request()->routeIs('financeiro.categoria*') ? 'active' : '' }}">
                            Categorias
                        </a>

                        <a href="{{ route('financeiro.grupos.index') }}"
                            class="list-group-item list-group-item-action
                            {{ request()->routeIs('financeiro.grupos*') ? 'active' : '' }}">
                            Grupos de despesas
                        </a>

                        <a href="{{ route('financeiro.atendimentos.index') }}"
                            class="list-group-item list-group-item-action
                            {{ request()->routeIs('financeiro.atendimentos*') ? 'active' : '' }}">
                            Atendimentos dos profissionais
                        </a>

                        <a href="{{ route('financeiro.contas_bancarias.index') }}"
                            class="list-group-item list-group-item-action
                            {{ request()->routeIs('financeiro.contas_bancarias*') ? 'active' : '' }}">
                            Contas Bancárias
                        </a>

                        <a href="{{ route('financeiro.cartoes.index') }}"
                            class="list-group-item list-group-item-action
                            {{ request()->routeIs('financeiro.cartoes*') ? 'active' : '' }}">
                            Cartões de crédito
                        </a>

                        <a href="{{ route('financeiro.formas.index') }}"
                            class="list-group-item list-group-item-action
                            {{ request()->routeIs('financeiro.formas*') ? 'active' : '' }}">
                            Formas de pagamento
                        </a>

                        <a href="{{ route('contas-a-pagar.index') }}"
                            class="list-group-item list-group-item-action
                            {{ request()->routeIs('contas-a-pagar*') ? 'active' : '' }}">
                            A Pagar
                        </a>

                        <a href="{{ route('contas-a-receber.index') }}"
                            class="list-group-item list-group-item-action
                            {{ request()->routeIs('contas-a-receber*') ? 'active' : '' }}">
                            A Receber
                        </a>

                        <a href="{{ route('financeiro.relatorios.resultado') }}"
                            class="list-group-item list-group-item-action
                            {{ request()->routeIs('financeiro.relatorios.resultado') ? 'active' : '' }}">
                            Resultado do período
                        </a>

                        <a href="{{ route('financeiro.relatorios.fluxo') }}"
                            class="list-group-item list-group-item-action
                            {{ request()->routeIs('financeiro.relatorios.fluxo') ? 'active' : '' }}">
                            Fluxo de caixa
                        </a>

                        <a href="{{ route('prestacoes.index') }}" class="list-group-item list-group-item-action">
                            Prestação de contas
                        </a>

                        <a href="{{ route('folhas.index') }}" class="list-group-item list-group-item-action">
                            Folha de consignações
                        </a>

                        <a href="{{ route('cobrancas.index') }}" class="list-group-item list-group-item-action {{ request()->routeIs('cobrancas.*') ? 'active' : '' }}">
                            Cobranças aos associados
                        </a>

                        <a href="{{ route('financeiro.ofx.index') }}" class="list-group-item list-group-item-action {{ request()->routeIs('financeiro.ofx.*') ? 'active' : '' }}">
                            Importar extrato (OFX)
                        </a>

                        <a href="{{ route('financeiro.exportar.index') }}" class="list-group-item list-group-item-action {{ request()->routeIs('financeiro.exportar.*', 'financeiro.importar-planilha.*') ? 'active' : '' }}">
                            Exportar / importar (contador)
                        </a>

                        <a href="{{ route('financeiro.contador.config') }}" class="list-group-item list-group-item-action {{ request()->routeIs('financeiro.contador.*') ? 'active' : '' }}">
                            Acesso do contador
                        </a>

                    </div>

                </div>

            </div>

            <!-- CONTEÚDO -->
            <div class="col-md-9 col-lg-10">

                <div class="rounded rounded-4 border bg-light p-3 mb-3">

                    <h3>
                        @yield('financeiro-content-header', 'Financeiro')
                    </h3>

                </div>

                <div class="">

                    @yield('financeiro-content')

                </div>

            </div>

        </div>

    </div>

@endsection
