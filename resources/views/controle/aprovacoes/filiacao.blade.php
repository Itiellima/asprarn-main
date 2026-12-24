@extends('layouts.main')

@section('title', 'ASPRA-RN - Pedido de filiação')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    @php
        $d = $pedido->dados ?? [];
        $v = fn ($k) => filled($d[$k] ?? null) ? $d[$k] : '—';
        $data = fn ($k) => filled($d[$k] ?? null) ? \Illuminate\Support\Carbon::parse($d[$k])->format('d/m/Y') : '—';
        $grupos = [
            'Dados pessoais' => ['Nome' => $v('nome'), 'CPF' => $v('cpf'), 'RG' => $v('rg') . ' ' . ($d['org_expedidor'] ?? ''), 'Nascimento' => $data('dt_nasc'),
                'Pai' => $v('nome_pai'), 'Mãe' => $v('nome_mae'), 'Estado civil' => $v('estado_civil'), 'Escolaridade' => $v('grau_instrucao'), 'Dependentes' => $v('dependentes')],
            'Dados militares' => ['Graduação' => $v('graduacao'), 'Nome de guerra' => $v('nome_guerra'), 'Nº de praça' => $v('nmr_praca'), 'Matrícula' => $v('matricula'),
                'OPM' => $v('opm'), 'Inclusão' => $data('dt_inclusao')],
            'Contato e endereço' => ['E-mail (login)' => $v('email'), 'Celular' => $v('tel_celular'), 'Residencial' => $v('tel_residencial'), 'Trabalho' => $v('tel_trabalho'),
                'Endereço' => trim(($d['logradouro'] ?? '') . ', ' . ($d['nmr'] ?? '') . ' ' . ($d['complemento'] ?? '')), 'Bairro' => $v('bairro'),
                'Cidade/UF' => ($d['cidade'] ?? '—') . '/' . ($d['uf'] ?? '—'), 'CEP' => $v('cep')],
            'Dados bancários' => ['Banco' => trim(($d['codigo'] ?? '') . ' ' . ($d['banco'] ?? '')) ?: '—', 'Agência' => $v('agencia'), 'Conta' => $v('conta'), 'Operação' => $v('operacao'), 'Tipo' => $v('tipo')],
            'Como conheceu a ASPRA' => ['Como' => $v('como_nos_encontrou_descricao'), 'Indicação' => $v('como_nos_encontrou_indicacao'), 'Observação' => $v('obs')],
        ];
    @endphp

    <div class="container py-4">
        <a href="{{ route('aprovacoes.index') }}" class="small"><i class="bi bi-arrow-left"></i> Autorizações</a>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2 mb-3">
            <div>
                <h3 class="mb-0">Pedido de filiação pelo site</h3>
                <div class="text-muted small">Enviado em {{ $pedido->created_at->format('d/m/Y \à\s H:i') }} pelo próprio militar, em "Quero me associar".</div>
            </div>
            <span class="badge fs-6 bg-{{ ['pendente' => 'warning text-dark', 'autorizado' => 'success', 'recusado' => 'danger'][$pedido->status] ?? 'secondary' }}">
                {{ ['pendente' => 'Aguardando autorização', 'autorizado' => 'Autorizado', 'recusado' => 'Recusado'][$pedido->status] ?? $pedido->status }}
            </span>
        </div>

        @if ($pedido->associado_id)
            <div class="alert alert-success">Filiação autorizada. <a href="{{ route('associado.show', $pedido->associado_id) }}">Abrir a ficha do associado</a>.</div>
        @endif

        <div class="row g-3">
            @if ($pedido->foto_path)
                <div class="col-md-2"><img src="{{ route('midia', ['path' => $pedido->foto_path]) }}" class="img-fluid rounded border" alt="Foto enviada"></div>
            @endif
            <div class="col">
                @foreach ($grupos as $titulo => $campos)
                    <div class="card mb-3">
                        <div class="card-header bg-primary text-white py-2"><strong>{{ $titulo }}</strong></div>
                        <div class="card-body py-2"><div class="row small">
                            @foreach ($campos as $rotulo => $valor)
                                <div class="col-md-4 mb-2"><div class="text-muted">{{ $rotulo }}</div>{{ $valor }}</div>
                            @endforeach
                        </div></div>
                    </div>
                @endforeach
            </div>
        </div>

        @if ($pedido->status === 'pendente')
            <p class="small text-muted">Para autorizar ou recusar, volte a <a href="{{ route('aprovacoes.index') }}">Autorizações</a>. Autorizado, o militar vira associado,
                recebe o login (e-mail e CPF como senha inicial) e o e-mail de boas-vindas.</p>
        @endif
    </div>
@endsection
