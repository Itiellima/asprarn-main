@extends('layouts.main')

@section('title', 'ASPRA-RN - O que você precisa?')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4" style="max-width: 1000px">
        @include('minha-area._topo', ['titulo' => 'O que você precisa?'])
        <p class="text-muted">Escolha abaixo. Se não achar, faça um requerimento ou peça um atendimento: a ASPRA responde por aqui.</p>
        <div class="row g-3">
            @foreach ([
                ['minha-area.atendimento', 'bi-calendar-check', 'Marcar atendimento', 'Com advogado, secretaria, financeiro ou social. Presencial, online ou por telefone.'],
                ['minha-area.convenios', 'bi-heart-pulse', 'Convênios', 'Clínica, dentista, exames, academia… Peça a guia de autorização na hora.'],
                ['meus-documentos.index', 'bi-file-earmark-text', 'Declarações e documentos', 'Declaração de associado e outros documentos.'],
                ['meus-protocolos.create', 'bi-folder-plus', 'Fazer um requerimento', 'Pedidos e autorizações à Diretoria, com número de protocolo.'],
                ['minhas-cobrancas.index', 'bi-cash-coin', 'Pagar mensalidade', 'Boleto, Pix, cartão ou transferência.'],
                ['meus-processos.index', 'bi-bank2', 'Meus processos', 'Acompanhe os processos que a ASPRA cuida para você.'],
                ['minha-area.video', 'bi-camera-video', 'Atendimento por vídeo', 'Fale com o jurídico, o administrativo ou os convênios por vídeo, sem sair da sua cidade.'],
                ['minha-area.juridico-informa', 'bi-megaphone', 'Jurídico informa', 'Vídeos, avisos, orientações e os trabalhos do Jurídico da ASPRA.'],
                ['minha-area.transmissoes', 'bi-broadcast', 'Transmissões ao vivo', 'Assembleias, reuniões e movimentos, ao vivo e gravados.'],
                ['minha-area.loja', 'bi-bag-heart', 'Loja da ASPRA', 'Brindes e artigos, com pagamento em Pix, boleto ou cartão parcelado.'],
                ['minha-area.avisos', 'bi-bell', 'Meus avisos', 'Escolha receber pelo WhatsApp, e-mail ou só aqui no sistema.'],
            ] as [$rota, $icone, $titulo, $texto])
                @if (\Illuminate\Support\Facades\Route::has($rota))
                    <div class="col-sm-6 col-lg-4">
                        <a href="{{ route($rota) }}" class="card h-100 shadow-sm text-decoration-none text-reset area-card">
                            <div class="card-body"><div class="fs-1 text-primary"><i class="bi {{ $icone }}"></i></div><div class="fw-semibold fs-5">{{ $titulo }}</div><div class="small text-muted">{{ $texto }}</div></div>
                        </a>
                    </div>
                @endif
            @endforeach
        </div>
        @if ($requerimentos->isNotEmpty())
            <h5 class="mt-4">Requerimentos que você pode fazer</h5>
            <div class="list-group shadow-sm">
                @foreach ($requerimentos as $t)<a href="{{ route('meus-protocolos.create', ['tipo' => $t->id]) }}" class="list-group-item list-group-item-action d-flex justify-content-between"><span><i class="bi bi-chevron-right text-primary"></i> {{ $t->nome }}</span>@if ($t->prazo_dias)<span class="small text-muted">resposta em até {{ $t->prazo_dias }} dias</span>@endif</a>@endforeach
            </div>
        @endif
    </div>
    <style>.area-card{transition:transform .15s}.area-card:hover{transform:translateY(-3px)}</style>
@endsection
