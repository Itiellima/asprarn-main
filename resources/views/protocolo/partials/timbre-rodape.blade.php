{{-- Rodapé do timbre: contatos do setor (ou os padrões da ASPRA), site e Instagram, com a faixa azul --}}
@php
    $ico = [
        'email' => '<svg viewBox="0 0 24 24"><rect x="1" y="4" width="22" height="16" rx="2" fill="#1800ad"/><path d="M2 6l10 7 10-7" stroke="#fff" stroke-width="1.6" fill="none"/></svg>',
        'site' => '<svg viewBox="0 0 24 24" fill="none" stroke="#1800ad" stroke-width="1.4"><circle cx="12" cy="12" r="10"/><ellipse cx="12" cy="12" rx="4.5" ry="10"/><path d="M2 12h20M4 6.5h16M4 17.5h16"/></svg>',
        'tel' => '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="12" fill="#1800ad"/><path d="M8.2 6.5l1.9-.4 1.2 3-1.3 1a8 8 0 0 0 3.9 3.9l1-1.3 3 1.2-.4 1.9c-.2.7-.9 1.1-1.6 1A11 11 0 0 1 7.2 8.1c-.1-.7.3-1.4 1-1.6z" fill="#fff"/></svg>',
        'insta' => '<svg viewBox="0 0 24 24" fill="none" stroke="#1800ad" stroke-width="1.8"><rect x="2.5" y="2.5" width="19" height="19" rx="5.5"/><circle cx="12" cy="12" r="4.4"/><circle cx="17.4" cy="6.6" r="1.1" fill="#1800ad" stroke="none"/></svg>',
    ];
@endphp
<div class="timbre-rod">
    <div class="tr-bloco"></div><div class="tr-faixa"></div>
    <div class="tr-branco">
        {{-- Duas linhas, como no timbre em Word: e-mail(s) e Instagram em cima; site e telefone(s) embaixo --}}
        <div class="tr-linha">@foreach ($t['emails'] as $e)<span class="tr-item">{!! $ico['email'] !!}{{ $e }}</span>@endforeach
            @if ($t['instagram'])<span class="tr-item">{!! $ico['insta'] !!}{{ $t['instagram'] }}</span>@endif</div>
        <div class="tr-linha"><span class="tr-item">{!! $ico['site'] !!}{{ $t['site'] }}</span>
            @foreach ($t['telefones'] as $f)<span class="tr-item">{!! $ico['tel'] !!}{{ $f }}</span>@endforeach</div>
    </div>
</div>
