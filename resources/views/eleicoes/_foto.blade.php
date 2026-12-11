{{-- Foto do candidato, ou as iniciais quando não tem foto. Espera $candidato e $tamanho (px). --}}
@if ($candidato->foto)
    <img src="{{ $candidato->foto->url }}" alt="Foto de {{ $candidato->nome }}" class="rounded-circle flex-shrink-0"
        style="width: {{ $tamanho }}px; height: {{ $tamanho }}px; object-fit: cover">
@else
    <span class="rounded-circle bg-secondary-subtle text-secondary d-inline-flex align-items-center justify-content-center fw-bold flex-shrink-0"
        style="width: {{ $tamanho }}px; height: {{ $tamanho }}px; font-size: {{ round($tamanho / 2.6) }}px" aria-hidden="true">
        {{ mb_strtoupper(collect(explode(' ', trim($candidato->nome)))->filter()->map(fn ($parte) => mb_substr($parte, 0, 1))->take(2)->implode('')) }}
    </span>
@endif
