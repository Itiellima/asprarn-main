@extends('financeiro.components.layout')

@section('financeiro-content-header')
    Acesso do contador
@endsection

@section('financeiro-content')
    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <p class="small text-muted">O contador entra com login próprio, só para <strong>ver e baixar</strong>: não altera nada. Ele vê apenas as áreas marcadas, nunca vê CPF, e precisa da verificação em duas etapas. Para criar o login dele: <a href="{{ route('usuarios.index') }}">Controle de Acesso</a> → "Novo usuário da equipe" → perfil <strong>Contador</strong>. A Presidência e o financeiro podem conferir o que ele vê em <a href="{{ route('contador.index') }}">Área do contador</a>.</p>
    <form method="POST" action="{{ route('financeiro.contador.salvar') }}" class="card">@csrf
        <div class="card-header bg-primary text-white"><strong>O que o contador pode ver</strong></div>
        <div class="card-body small">
            @foreach (\App\Models\ContadorConfig::AREAS as $k => [$nome, $explica])
                <div class="form-check"><input class="form-check-input" type="checkbox" name="areas[]" value="{{ $k }}" id="a_{{ $k }}" @checked($cfg->pode($k))>
                    <label class="form-check-label" for="a_{{ $k }}"><strong>{{ $nome }}</strong> – {{ $explica }}</label></div>
            @endforeach
            <div class="form-check mt-2"><input type="hidden" name="mostrar_nomes" value="0"><input class="form-check-input" type="checkbox" name="mostrar_nomes" value="1" id="mn" @checked($cfg->mostrar_nomes)>
                <label class="form-check-label" for="mn">Mostrar os nomes dos associados nas receitas e cobranças (sem marcar, aparece só "associado")</label></div>

            <h6 class="mt-4">Contadores com acesso</h6>
            <table class="table table-sm"><thead><tr><th>Nome</th><th>E-mail</th><th>Duas etapas</th><th>Acesso até</th></tr></thead><tbody>
                @forelse ($contadores as $u)
                    <tr><td>{{ $u->name }}</td><td>{{ $u->email }}</td><td>{!! $u->two_factor_confirmed_at ? '<span class="badge bg-success">ativa</span>' : '<span class="badge bg-warning text-dark">pendente</span>' !!}</td>
                        <td><input type="date" name="validade[{{ $u->id }}]" value="{{ $u->acesso_expira_em ? \Carbon\Carbon::parse($u->acesso_expira_em)->toDateString() : '' }}" class="form-control form-control-sm w-auto"></td></tr>
                @empty<tr><td colspan="4" class="text-muted">Nenhum contador cadastrado.</td></tr>@endforelse
            </tbody></table>
            <div class="text-muted">Data vazia = sem prazo. Depois da data, o login do contador para de funcionar.</div>
        </div>
        <div class="card-footer text-end"><button class="btn btn-primary btn-sm">Salvar</button></div>
    </form>
@endsection
