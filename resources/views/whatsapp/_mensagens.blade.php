@foreach ($c->mensagens as $m)
    @if ($m->direcao === 'sistema')
        <div class="text-center small text-muted my-2"><i class="bi bi-info-circle"></i> {{ $m->texto }} · {{ $m->created_at->format('d/m H:i') }}</div>
    @elseif ($m->direcao === 'nota')
        <div class="d-flex justify-content-center my-2"><div class="px-3 py-2 rounded small" style="background:#fff3cd;max-width:80%">
            <strong><i class="bi bi-lock"></i> Nota interna de {{ $m->autor_nome }}</strong> (o associado não vê)<br><span style="white-space:pre-line">{{ $m->texto }}</span>
            <div class="text-muted" style="font-size:.75rem">{{ $m->created_at->format('d/m/Y H:i') }}</div></div></div>
    @else
        @php $sai = $m->direcao === 'saida'; @endphp
        <div class="d-flex {{ $sai ? 'justify-content-end' : 'justify-content-start' }} my-1">
            <div class="px-3 py-2 rounded shadow-sm" style="max-width:75%;background:{{ $sai ? '#d9fdd3' : '#fff' }}">
                @if ($sai)<div class="small fw-bold">{{ $m->autor_nome }}</div>@endif
                @if ($m->texto)<div style="white-space:pre-line">{{ $m->texto }}</div>@endif
                @if ($m->midia_url)<div><a href="{{ $m->midia_url }}" target="_blank" rel="noopener"><i class="bi bi-paperclip"></i> {{ $m->midia_tipo ?: 'arquivo' }}</a></div>@endif
                @if ($m->temArquivo() || $m->arquivo_aviso)@include('whatsapp._arquivo')@endif
                <div class="text-end text-muted" style="font-size:.72rem">{{ $m->created_at->format('d/m H:i') }}
                    @if ($sai)
                        @if ($m->envio === 'enviada')<i class="bi bi-check2-all text-primary" title="Entregue ao WhatsApp"></i>
                        @elseif ($m->envio === 'falhou')<i class="bi bi-exclamation-triangle text-danger" title="Não foi enviada"></i>
                        @else<i class="bi bi-clock" title="Enviando"></i>@endif
                    @endif
                </div>
            </div>
        </div>
    @endif
@endforeach
