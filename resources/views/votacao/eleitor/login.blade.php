@extends('votacao.eleitor.layout')
@section('content')
<div class="row justify-content-center"><div class="col-md-6 col-lg-4">
    @if ($logado)
        <div class="alert alert-light border small">Você já está conectado. Para liberar outra votação, informe o código dela abaixo, ou <a href="{{ route('votacao.lista') }}">volte para a VOTAÇÃO</a>.</div>
    @endif
    <div class="card shadow-sm"><div class="card-header text-center fw-bold text-secondary fs-5">ENTRAR</div><div class="card-body">
        <form method="POST" action="{{ route('votacao.entrar.enviar') }}">@csrf
            <div class="input-group mb-3"><span class="input-group-text"><i class="bi bi-person"></i></span>
                <input name="cpf" value="{{ old('cpf') }}" class="form-control form-control-lg" placeholder="Informe o CPF" inputmode="numeric" autocomplete="username" required></div>
            <div class="input-group mb-3"><span class="input-group-text"><i class="bi bi-key"></i></span>
                <input name="codigo" class="form-control form-control-lg text-uppercase" placeholder="Código de acesso (ex.: ABCD-2345)" autocomplete="off" required></div>
            <button class="btn btn-votar w-100">Entrar</button>
        </form>
    </div></div>
    <p class="small text-muted mt-3 text-center">Tem acesso ao sistema da ASPRA? <a href="{{ route('login') }}">Entre com a sua senha</a> e vote pela área do associado.<br>O código de acesso é só para quem não consegue entrar: peça à Comissão Eleitoral.</p>
</div></div>
@endsection
