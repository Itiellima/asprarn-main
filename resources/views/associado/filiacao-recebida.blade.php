@extends('layouts.main')

@section('title', 'AspraRN - Pedido de filiação recebido')

@section('content')
    <div class="container py-5" style="max-width: 760px">
        <div class="card shadow border-0">
            <div class="card-header text-white text-center py-3" style="background:#0a499c">
                <h4 class="mb-0"><i class="bi bi-check2-circle me-1"></i> Pedido de filiação recebido</h4>
            </div>
            <div class="card-body p-4">
                <p>Obrigado, <strong>{{ $pedido['nome'] }}</strong>! Recebemos o seu pedido para se associar à ASPRA PM/RN.</p>
                <p>A Presidência vai conferir os seus dados. Quando a filiação for autorizada, você recebe um aviso no e-mail
                    <strong>{{ $pedido['email'] }}</strong> e já pode entrar no sistema com esse e-mail. A senha inicial é o seu CPF, só os números,
                    e o sistema pede para você criar uma senha nova no primeiro acesso.</p>
                <p class="mb-0 text-muted small">Até lá, o login ainda não funciona. Se precisar, fale com a ASPRA pelo WhatsApp.</p>
            </div>
        </div>
    </div>
@endsection
