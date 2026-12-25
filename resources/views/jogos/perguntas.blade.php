@extends('layouts.main')

@section('title', 'ASPRA-RN - Perguntas dos jogos')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4">
        <h3>Perguntas dos jogos</h3>
        <p class="small text-muted">Quiz da ASPRA (adultos) e quiz das crianças, no Espaço de lazer da Minha Página. Use para divulgar direitos, serviços e datas da ASPRA de forma leve.</p>
        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
        @foreach ($perguntas->concat([new \App\Models\JogoPergunta(['publico' => 'adulto', 'opcoes' => ['', '', '', ''], 'correta' => 0, 'ativo' => true])]) as $p)
            <form method="POST" action="{{ $p->exists ? route('jogos.perguntas.update', $p) : route('jogos.perguntas.store') }}" class="card card-body small mb-2 {{ $p->exists ? '' : 'border-primary' }}">@csrf @if ($p->exists) @method('PUT') @endif
                <div class="row g-2">
                    <div class="col-md-2"><select name="publico" class="form-select form-select-sm"><option value="adulto" @selected($p->publico === 'adulto')>Adultos</option><option value="infantil" @selected($p->publico === 'infantil')>Crianças</option></select></div>
                    <div class="col-md-10"><input name="pergunta" class="form-control form-control-sm" value="{{ $p->pergunta }}" placeholder="{{ $p->exists ? '' : 'Nova pergunta' }}" required maxlength="300"></div>
                    @foreach (range(0, 3) as $k)
                        <div class="col-md-3 d-flex gap-1 align-items-center"><input type="radio" name="correta" value="{{ $k }}" @checked((int) $p->correta === $k) title="Resposta certa"><input name="opcoes[]" class="form-control form-control-sm" value="{{ $p->opcoes[$k] ?? '' }}" placeholder="Resposta {{ $k + 1 }}" maxlength="120"></div>
                    @endforeach
                    <div class="col-md-9"><input name="explicacao" class="form-control form-control-sm" value="{{ $p->explicacao }}" placeholder="Explicação que aparece depois de responder" maxlength="400"></div>
                    <div class="col-md-3 d-flex gap-2 align-items-center"><label><input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1" @checked($p->ativo)> ativa</label><button class="btn btn-sm btn-outline-primary ms-auto">{{ $p->exists ? 'Salvar' : 'Criar' }}</button></div>
                </div>
            </form>
        @endforeach
    </div>
@endsection
