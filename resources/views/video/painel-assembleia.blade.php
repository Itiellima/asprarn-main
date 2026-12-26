@extends('layouts.main')

@section('title', 'ASPRA-RN - Painel: ' . $t->titulo)

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div><h3 class="mb-0"><i class="bi bi-broadcast"></i> {{ $t->titulo }}</h3>
                <small class="text-muted">{{ \App\Models\Video\Transmissao::TIPOS[$t->tipo] }} · {{ $t->inicio_previsto->format('d/m/Y H:i') }} ·
                    <span class="badge text-bg-{{ \App\Models\Video\Transmissao::STATUS[$t->status][1] }}">{{ \App\Models\Video\Transmissao::STATUS[$t->status][0] }}</span></small></div>
            <div class="d-flex gap-2">
                <a href="{{ route('transmissoes.index') }}" class="btn btn-sm btn-outline-secondary">Voltar</a>
                <a href="{{ route('transmissoes.relatorio', $t) }}" target="_blank" class="btn btn-sm btn-primary"><i class="bi bi-file-earmark-text"></i> Relatório de presença e votações</a>
            </div>
        </div>
        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

        <div class="row g-3">
            <div class="col-lg-7">
                <div class="card shadow-sm mb-3" id="votacoes">
                    <div class="card-header text-white fw-semibold" style="background:#0a499c"><i class="bi bi-check2-square"></i> Votações</div>
                    <div class="card-body">
                        @forelse ($t->votacoes as $v)
                            <div class="border rounded p-2 mb-2">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div><b>{{ $v->pergunta }}</b>
                                        <div class="small text-muted">{{ \App\Models\Video\Votacao::MODOS[$v->modo] }} · {{ $v->votos_count }} voto(s)</div></div>
                                    <span class="badge text-bg-{{ ['rascunho' => 'secondary', 'aberta' => 'warning', 'encerrada' => 'dark'][$v->status] }}">{{ ['rascunho' => 'Não aberta', 'aberta' => 'Aberta', 'encerrada' => 'Encerrada'][$v->status] }}</span>
                                </div>
                                @if (!$v->resultadoVisivel())
                                    <div class="small text-muted mt-2"><i class="bi bi-lock"></i> Votação secreta: o resultado aparece depois de encerrada.</div>
                                @else
                                @php $res = $v->resultado(); $tot = max(1, array_sum($res)); @endphp
                                <div class="small mt-2">
                                    @foreach ($res as $op => $n)
                                        <div class="d-flex justify-content-between"><span>{{ $op }}</span><b>{{ $n }} ({{ number_format($n / $tot * 100, 1, ',', '.') }}%)</b></div>
                                        <div class="progress mb-1" style="height:6px"><div class="progress-bar" style="width:{{ $n / $tot * 100 }}%"></div></div>
                                    @endforeach
                                </div>
                                @endif
                                @if ($v->status !== 'encerrada')
                                    <form method="POST" action="{{ route('transmissoes.votacoes.mudar', [$t, $v]) }}" class="mt-1">@csrf
                                        <input type="hidden" name="acao" value="{{ $v->status === 'rascunho' ? 'abrir' : 'encerrar' }}">
                                        <button class="btn btn-sm {{ $v->status === 'rascunho' ? 'btn-warning' : 'btn-dark' }}">{{ $v->status === 'rascunho' ? 'Abrir votação' : 'Encerrar votação' }}</button>
                                    </form>
                                @endif
                            </div>
                        @empty
                            <p class="text-muted small">Nenhuma votação criada.</p>
                        @endforelse

                        <form method="POST" action="{{ route('transmissoes.votacoes.store', $t) }}" class="border-top pt-2 mt-2">@csrf
                            <div class="fw-semibold small mb-1">Nova votação</div>
                            <input name="pergunta" class="form-control form-control-sm mb-1" placeholder="Pergunta (ex.: Aprova a prestação de contas de 2026?)" required maxlength="500" value="{{ old('pergunta') }}">
                            <textarea name="opcoes" rows="3" class="form-control form-control-sm mb-1" placeholder="Uma opção por linha" required>{{ old('opcoes', "Aprovo\nNão aprovo\nAbstenção") }}</textarea>
                            <div class="d-flex gap-2 align-items-center">
                                <select name="modo" class="form-select form-select-sm w-auto">@foreach (\App\Models\Video\Votacao::MODOS as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select>
                                <button class="btn btn-sm btn-primary">Criar votação</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="card shadow-sm">
                    <div class="card-header fw-semibold d-flex justify-content-between"><span><i class="bi bi-people"></i> Presentes</span><span class="badge text-bg-primary">{{ $presentes->count() }}</span></div>
                    <ul class="list-group list-group-flush small" style="max-height:520px;overflow:auto">
                        @forelse ($presentes as $p)
                            <li class="list-group-item d-flex justify-content-between">
                                <span>{{ $p->associado?->nome ?? $p->user?->name }}<div class="text-muted">entrou {{ $p->entrou_em->format('H:i') }} · {{ $p->minutos }} min</div></span>
                                <span class="font-monospace text-muted">{{ $p->codigo }}</span>
                            </li>
                        @empty
                            <li class="list-group-item text-muted">Ninguém entrou ainda.</li>
                        @endforelse
                    </ul>
                </div>
                <div class="small text-muted mt-2">Atualize a página para ver novos presentes e votos.</div>
            </div>
        </div>
    </div>
@endsection
