{{-- $rota, $de (atendimento ou reunião), $texto, $classe --}}
@php
    $salvas = $de->gravacoesSalvas();
    $podeExcluir = $salvas && app(\App\Services\Video\GravacaoService::class)->podeExcluir(auth()->user(), $de);
@endphp
@foreach ($salvas as $i => $g)
    @if ($g['excluida_em'] ?? null)
        <span class="small text-muted {{ str_contains($classe, 'btn') ? 'align-self-center' : $classe }}">Gravação{{ count($salvas) === 1 ? '' : ' ' . ($i + 1) }} excluída em {{ \Illuminate\Support\Carbon::parse($g['excluida_em'])->format('d/m/Y') }}</span>
        @continue
    @endif
    <a href="{{ route($rota, [$de, 'n' => $i + 1]) }}" target="_blank" class="{{ $classe }}">{{ count($salvas) === 1 ? $texto : 'Gravação ' . ($i + 1) }}@if (count($salvas) > 1 && $g['em']) ({{ \Illuminate\Support\Carbon::parse($g['em'])->format('H:i') }})@endif</a>
    @if ($podeExcluir)@include('video._excluir_gravacao', ['acao' => route($rota . '.excluir', [$de, $i + 1]), 'rotulo' => 'Excluir'])@endif
@endforeach
