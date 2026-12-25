{{-- Texto do documento publicado, com as assinaturas e o código para conferir --}}
<div class="card shadow-sm">
    <div class="card-body">
        <div class="text-center mb-3"><img src="{{ asset('img/aspra-logo-noname.png') }}" alt="ASPRA PM/RN" style="height:64px" onerror="this.remove()"></div>
        <div class="texto-documento" style="text-align: justify">{!! $doc->conteudoHtml() !!}</div>
        <style>.texto-documento p{margin-bottom:.6rem;text-indent:1.5cm}.texto-documento table{border-collapse:collapse;width:100%}.texto-documento td,.texto-documento th{border:1px solid #999;padding:4px 6px}.texto-documento blockquote{margin-left:4cm;font-size:.92em}</style>
        @if ($doc->assinaturas->isNotEmpty())
            <hr>
            @foreach ($doc->assinaturas as $a)
                <div class="small text-center mb-2"><strong>{{ $a->nome }}</strong>@if ($a->cargo)<br>{{ $a->cargo }}@endif
                    <div class="text-muted">Assinado eletronicamente em {{ $a->assinado_em->format('d/m/Y H:i') }} · confira em
                        <a href="{{ route('protocolo.verificar', $a->codigo) }}" target="_blank">{{ route('protocolo.verificar', $a->codigo) }}</a></div></div>
            @endforeach
        @endif
    </div>
</div>
