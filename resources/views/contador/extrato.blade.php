@extends('contador._layout')
@section('contador')
    @include('contador._resumo')
    <form method="GET" class="mb-2 small"><input type="hidden" name="de" value="{{ $de->toDateString() }}"><input type="hidden" name="ate" value="{{ $ate->toDateString() }}">
        <select name="conta_id" class="form-select form-select-sm w-auto d-inline" onchange="this.form.submit()"><option value="">Todas as contas</option>@foreach ($contas as $c)<option value="{{ $c->id }}" @selected($conta == $c->id)>{{ $c->nome }}</option>@endforeach</select></form>
    @include('contador._tabela_lanc', ['linhas' => $movimentos])
@endsection
