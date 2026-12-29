{{-- Cabeçalho do timbre: brasão (geral, sem a balança; ou do Jurídico, com a balança) e, se escolhido, o nome do departamento --}}
<div class="timbre-cab">
    <img src="{{ asset('img/timbre/cabecalho-' . $t['brasao'] . '.png') }}" alt="ASPRA PM/RN">
    @if ($t['departamento'])<div class="timbre-depto">{{ $t['departamento'] }}</div>@endif
</div>
