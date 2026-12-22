@extends('layouts.main')

@section('title', 'ASPRA-RN - Verificar documento')

@section('content')
    <div class="container py-5" style="max-width: 640px">
        <h3 class="mb-3">Verificação de documento</h3>

        @if ($a)
            @php $d = $a->documento; @endphp
            <div class="alert {{ $d->cancelado() ? 'alert-warning' : 'alert-success' }}">
                <i class="bi {{ $d->cancelado() ? 'bi-exclamation-triangle' : 'bi-patch-check' }} me-1"></i>
                @if ($d->cancelado())
                    A assinatura existe, mas o documento foi <strong>cancelado</strong> em {{ $d->cancelado_em->format('d/m/Y') }}.
                @else
                    Assinatura <strong>válida</strong>.
                @endif
            </div>
            <dl class="row">
                <dt class="col-sm-4">Código</dt><dd class="col-sm-8">{{ $a->codigo }}</dd>
                <dt class="col-sm-4">Documento</dt><dd class="col-sm-8">{{ $d->especieDescricao() }} nº {{ $d->numeroDocumento() }} (ASPRA PM/RN)</dd>
                <dt class="col-sm-4">Processo</dt><dd class="col-sm-8">{{ $d->processo->numero }}</dd>
                <dt class="col-sm-4">Assinado por</dt><dd class="col-sm-8">{{ $a->nome }}@if ($a->cargo), {{ $a->cargo }}@endif</dd>
                <dt class="col-sm-4">Data e hora</dt><dd class="col-sm-8">{{ $a->assinado_em->format('d/m/Y H:i') }}</dd>
                <dt class="col-sm-4">Outras assinaturas</dt><dd class="col-sm-8">{{ $d->assinaturas->where('id', '!=', $a->id)->pluck('nome')->join(', ') ?: '—' }}</dd>
            </dl>
            <p class="small text-muted">O conteúdo do documento não é mostrado aqui. Confira se o número do documento e os nomes batem com o papel que você tem em mãos.</p>
        @else
            <div class="alert alert-danger">Nenhum documento encontrado com o código <strong>{{ $codigo }}</strong>.</div>
        @endif
    </div>
@endsection
