@extends('layouts.main')

@section('title', 'ASPRA-RN - Assistente de IA')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4" style="max-width: 980px">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
            <div>
                <h3 class="mb-1"><i class="bi bi-stars"></i> Assistente de IA</h3>
                <p class="text-muted small mb-0">Peça ofícios, e-mails, comunicados, resumos ou tire dúvidas de redação. Não coloque aqui dados pessoais de associados sem necessidade. A IA pode errar: confira antes de usar.</p>
            </div>
            <div class="small text-muted text-end">Você usou {{ $usos }}{{ $limite ? " de {$limite}" : '' }} neste mês.
                @if (\App\Models\IaConfiguracao::atual()->conector_ativo)<br><a href="{{ route('ia.conector') }}">Usar o sistema de dentro do Claude →</a>@endif</div>
        </div>
        <div class="card shadow-sm mt-3"><div class="card-body">
            @include('ia._botao', ['funcao' => 'assistente', 'rotulo' => 'Fazer um pedido', 'pedeInstrucao' => true,
                'placeholder' => 'Ex.: Escreva um ofício ao Comandante-Geral pedindo audiência para tratar das promoções de 2027.'])
        </div></div>
        <script>document.addEventListener('DOMContentLoaded', () => { const c = document.querySelector('.collapse'); if (c) c.classList.add('show'); });</script>
    </div>
@endsection
