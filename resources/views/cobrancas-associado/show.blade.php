@extends('layouts.main')

@section('title', 'ASPRA-RN - Pagar cobrança')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4" style="max-width: 820px">
        <a href="{{ route('minhas-cobrancas.index') }}" class="small">← Minhas cobranças</a>
        <h3 class="mt-2 mb-1">{{ $c->descricao }}</h3>
        <div class="mb-3">Nº {{ $c->numero }} · vencimento {{ $c->vencimento->format('d/m/Y') }} · <strong>R$ {{ number_format($c->valor, 2, ',', '.') }}</strong> <span class="badge bg-{{ $c->cor() }}">{{ $c->situacao() }}</span></div>
        @if ((int) $c->parcelas > 1)<div class="alert alert-info py-2"><i class="bi bi-credit-card"></i> Parcelado em <b>{{ $c->parcelas }}x</b> de R$ {{ number_format($c->valor / $c->parcelas, 2, ',', '.') }} no cartão de crédito.</div>@endif

        @if ($c->status === 'paga')
            <div class="alert alert-success">Pagamento recebido em {{ $c->pago_em?->format('d/m/Y') }}. Obrigado!</div>
        @elseif ($c->status === 'cancelada')
            <div class="alert alert-secondary">Esta cobrança foi cancelada.</div>
        @else
            @if ($c->link_pagamento)
                <a href="{{ $c->link_pagamento }}" target="_blank" rel="noopener" class="btn btn-success mb-3"><i class="bi bi-credit-card"></i> Pagar online (cartão, boleto ou Pix)</a>
            @endif
            <div class="row g-3">
                @if ($c->tipo?->aceita('boleto') && ($c->boleto_url || $c->linha_digitavel))
                    <div class="col-md-6"><div class="card h-100"><div class="card-header"><strong><i class="bi bi-upc"></i> Boleto</strong></div><div class="card-body small">
                        @if ($c->boleto_url)<a href="{{ $c->boleto_url }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm mb-2"><i class="bi bi-download"></i> Baixar o boleto (PDF)</a>@endif
                        @if ($c->linha_digitavel)<div>Linha digitável:</div><div class="input-group input-group-sm"><input class="form-control font-monospace" readonly value="{{ $c->linha_digitavel }}" id="linha"><button class="btn btn-outline-dark" type="button" onclick="navigator.clipboard.writeText(document.getElementById('linha').value);this.textContent='Copiado'">Copiar</button></div>@endif
                    </div></div></div>
                @endif
                @if ($c->tipo?->aceita('pix') && $c->pix_copia_cola)
                    <div class="col-md-6"><div class="card h-100"><div class="card-header"><strong><i class="bi bi-qr-code"></i> Pix</strong></div><div class="card-body small text-center">
                        @if ($c->pix_qrcode)<img src="data:image/png;base64,{{ $c->pix_qrcode }}" alt="QR Code Pix" style="width: 200px">@elseif ($qrSvg)<div style="width:200px;margin:auto">{!! $qrSvg !!}</div>@endif
                        <div class="input-group input-group-sm mt-2"><input class="form-control font-monospace" readonly value="{{ $c->pix_copia_cola }}" id="pix"><button class="btn btn-outline-dark" type="button" onclick="navigator.clipboard.writeText(document.getElementById('pix').value);this.textContent='Copiado'">Copiar</button></div>
                        <div class="text-muted mt-1">Abra o aplicativo do seu banco, escolha Pix → "copia e cola" ou leia o QR Code.</div>
                    </div></div></div>
                @endif
                @if ($c->tipo?->aceita('transferencia') && $cfg->dados_transferencia)
                    <div class="col-md-6"><div class="card h-100"><div class="card-header"><strong><i class="bi bi-bank"></i> Transferência bancária</strong></div><div class="card-body small" style="white-space: pre-line">{{ $cfg->dados_transferencia }}
                        <div class="text-muted mt-2">Coloque o número {{ $c->numero }} na descrição da transferência.</div></div></div></div>
                @endif
            </div>
            @if ($cfg->instrucoes)<div class="small text-muted mt-3">{{ $cfg->instrucoes }}</div>@endif
        @endif
    </div>
@endsection
