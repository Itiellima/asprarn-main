@php $url = $m->arquivo_caminho ? route('atendimento.arquivo', [$c, $m]) : null; @endphp
@if ($m->arquivo_aviso)
    <div class="small text-muted"><i class="bi bi-paperclip"></i> {{ $m->arquivo_aviso }}</div>
@elseif (!$url)
    <div class="small text-muted"><i class="bi bi-clock-history"></i> {{ $m->arquivo_nome }}: arquivo removido em {{ $m->arquivo_removido_em?->format('d/m/Y') }}, no fim do prazo de guarda</div>
@else
    @if ($m->arquivo_tipo === 'imagem')
        <a href="{{ $url }}" target="_blank" rel="noopener"><img src="{{ $url }}" alt="{{ $m->arquivo_nome }}" class="rounded" style="max-width:100%;max-height:260px"></a>
    @elseif ($m->arquivo_tipo === 'audio')
        <audio controls preload="none" src="{{ $url }}" style="max-width:100%;width:280px"></audio>
    @else
        <a href="{{ $url }}" target="_blank" rel="noopener"><i class="bi bi-file-earmark-text"></i> {{ $m->arquivo_nome }}</a>
    @endif
    <div class="d-flex flex-wrap align-items-center gap-2" style="font-size:.75rem">
        <span class="text-muted">{{ \App\Services\Whatsapp\ArquivoAtendimento::tamanho($m->arquivo_bytes) }}</span>
        <a href="{{ $url }}?baixar=1">Baixar</a>
        <form method="POST" action="{{ route('atendimento.arquivo.guardar', [$c, $m]) }}">@csrf
            <button class="btn btn-link p-0 align-baseline" style="font-size:.75rem" title="{{ $m->arquivo_guardado_em ? 'Volta a ser apagado no fim do prazo' : 'Não será apagado no fim do prazo' }}">
                <i class="bi bi-bookmark{{ $m->arquivo_guardado_em ? '-fill' : '' }}"></i> {{ $m->arquivo_guardado_em ? 'Guardado' : 'Guardar' }}</button>
        </form>
    </div>
@endif
