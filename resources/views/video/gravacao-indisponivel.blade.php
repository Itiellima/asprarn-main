@extends('layouts.main')

@section('title', 'ASPRA-RN - Gravação indisponível')

@section('content')
    <div class="container py-5" style="max-width:640px">
        <div class="card shadow-sm"><div class="card-body">
            @if ($gravacao['excluida_em'] ?? null)
                <h4><i class="bi bi-camera-video-off"></i> Gravação excluída</h4>
                <p class="mb-0">Esta gravação foi excluída em {{ \Illuminate\Support\Carbon::parse($gravacao['excluida_em'])->format('d/m/Y \à\s H:i') }}{{ $detalhes ? ' por ' . $gravacao['excluida_por'] . '. Motivo: ' . $gravacao['motivo'] : '' }}.</p>
            @else
                <h4><i class="bi bi-camera-video-off"></i> Gravação não encontrada</h4>
                <p>O registro existe, mas o vídeo não está mais no armazenamento do sistema. Se você precisa dele, fale com a ASPRA.</p>
                @if ($excluir)
                    <p class="small text-muted">Se o vídeo foi apagado de propósito, dê baixa aqui: o registro passa a mostrar a gravação como excluída.</p>
                    @include('video._excluir_gravacao', ['acao' => $excluir, 'rotulo' => 'Dar baixa na gravação'])
                @endif
            @endif
        </div></div>
    </div>
@endsection
