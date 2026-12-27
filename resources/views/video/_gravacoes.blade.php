{{-- $rota, $de (atendimento ou reunião), $texto, $classe --}}
@php($salvas = $de->gravacoesSalvas())
@foreach ($salvas as $i => $g)
    <a href="{{ route($rota, [$de, 'n' => $i + 1]) }}" target="_blank" class="{{ $classe }}">{{ count($salvas) === 1 ? $texto : 'Gravação ' . ($i + 1) }}@if (count($salvas) > 1 && $g['em']) ({{ \Illuminate\Support\Carbon::parse($g['em'])->format('H:i') }})@endif</a>
@endforeach
