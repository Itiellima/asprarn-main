@extends('layouts.main')

@section('title', 'ASPRA-RN - Verificar assinatura')

@section('content')
    <div class="container py-5" style="max-width: 640px">
        <h3 class="mb-3">Verificação de assinatura</h3>

        @if ($assinatura && $prestacao)
            <div class="alert {{ $assinatura->invalidada_em ? 'alert-warning' : 'alert-success' }}">
                <i class="bi {{ $assinatura->invalidada_em ? 'bi-exclamation-triangle' : 'bi-patch-check' }} me-1"></i>
                @if ($assinatura->invalidada_em)
                    Esta assinatura existiu, mas foi <strong>invalidada</strong> em {{ $assinatura->invalidada_em->format('d/m/Y') }}
                    porque a prestação foi reaberta para correção.
                @else
                    Assinatura <strong>válida</strong>.
                @endif
            </div>
            <dl class="row">
                <dt class="col-sm-4">Código</dt><dd class="col-sm-8">{{ $assinatura->codigo }}</dd>
                <dt class="col-sm-4">Documento</dt><dd class="col-sm-8">Prestação de contas de {{ $prestacao->competenciaDescricao() }} (ASPRA PM/RN)</dd>
                <dt class="col-sm-4">Código do documento</dt><dd class="col-sm-8">{{ strtoupper(substr($assinatura->hash_resumo, 0, 4) . '-' . substr($assinatura->hash_resumo, 4, 4) . '-' . substr($assinatura->hash_resumo, 8, 4)) }}</dd>
                <dt class="col-sm-4">Assinado por</dt><dd class="col-sm-8">{{ $assinatura->nome }} ({{ $assinatura->papelDescricao() }})</dd>
                <dt class="col-sm-4">Data e hora</dt><dd class="col-sm-8">{{ $assinatura->assinado_em->format('d/m/Y H:i') }}</dd>
            </dl>
            <p class="small text-muted">
                Confira se o código do documento acima é o mesmo impresso na prestação de contas que você tem em mãos.
            </p>
        @else
            <div class="alert alert-danger">
                Nenhuma assinatura encontrada com o código <strong>{{ $codigo }}</strong>.
            </div>
        @endif
    </div>
@endsection
