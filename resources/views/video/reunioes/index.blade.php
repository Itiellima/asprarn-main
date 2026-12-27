@extends('layouts.main')

@section('title', 'ASPRA-RN - Reuniões por vídeo')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4">
        <h3><i class="bi bi-people"></i> Reuniões por vídeo</h3>
        <p class="text-muted small mb-3">Reuniões fechadas, só com os convidados: Diretoria e Conselhos, setores e regionais, conveniadas e Jurídico. Quem é de fora entra com nome, CPF e código e aguarda na sala de espera até você aceitar.</p>
        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

        @if ($tipos)
            <form method="POST" action="{{ route('reunioes.store') }}" class="card shadow-sm mb-4" id="nova-reuniao">@csrf
                <div class="card-header" style="background:#0a499c;color:#fff"><b><i class="bi bi-plus-circle"></i> Marcar reunião</b></div>
                <div class="card-body row g-2">
                    <div class="col-md-6"><label class="form-label small">Assunto</label><input name="titulo" class="form-control form-control-sm" required maxlength="200" value="{{ old('titulo') }}" placeholder="Ex.: Reunião com os diretores das regionais"></div>
                    <div class="col-md-3"><label class="form-label small">Tipo</label>
                        <select name="tipo" id="r-tipo" class="form-select form-select-sm">@foreach ($tipos as $k)<option value="{{ $k }}" @selected(old('tipo') === $k)>{{ \App\Models\Reuniao\Reuniao::TIPOS[$k] }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label small">Data e hora</label><input type="datetime-local" name="inicio_previsto" class="form-control form-control-sm" value="{{ old('inicio_previsto', now()->addDay()->setTime(9, 0)->format('Y-m-d\TH:i')) }}"></div>

                    <div class="col-md-6 r-campo" data-tipos="setor"><label class="form-label small">Setor</label>
                        <select name="unidade_id" class="form-select form-select-sm">@if (auth()->user()->hasAnyRole(['presidente', 'presidente_deliberativo']))<option value="">— nenhum —</option>@endif
                            @foreach ($setores as $s)<option value="{{ $s->id }}" @selected(old('unidade_id') == $s->id)>{{ $s->rotulo() }}</option>@endforeach</select></div>
                    @if (auth()->user()->hasAnyRole(['presidente', 'presidente_deliberativo']))
                        <div class="col-md-3 r-campo" data-tipos="setor diretoria"><label class="form-label small">Regional (opcional)</label>
                            <select name="regional_id" class="form-select form-select-sm"><option value="">—</option>@foreach ($regionais as $rg)<option value="{{ $rg->id }}">{{ $rg->nome }}</option>@endforeach</select></div>
                    @endif
                    <div class="col-md-9 r-campo" data-tipos="juridico"><label class="form-label small">Caso do Jurídico</label>
                        <select name="caso_id" class="form-select form-select-sm"><option value="">Escolha o caso…</option>@foreach ($casos as $c)<option value="{{ $c->id }}" @selected(old('caso_id') == $c->id)>{{ $c->numero }} – {{ \Illuminate\Support\Str::limit($c->titulo, 80) }}</option>@endforeach</select>
                        <div class="form-text">A reunião fica ligada ao caso, com o mesmo sigilo, e é registrada no andamento.</div></div>

                    <div class="col-md-4"><label class="form-label small">Tamanho</label>
                        <select name="modo" id="r-modo" class="form-select form-select-sm">
                            <option value="sistema" @selected(old('modo') !== 'ampla')>Até {{ \App\Models\Reuniao\Reuniao::LIMITE_SISTEMA }} pessoas (dentro do sistema)</option>
                            <option value="ampla" @selected(old('modo') === 'ampla')>Ampla, até {{ \App\Models\Reuniao\Reuniao::LIMITE_AMPLA }} pessoas</option>
                        </select></div>
                    <div class="col-md-8" id="r-link">
                        @if ($servidorProprio)
                            <div class="small text-success mt-4"><i class="bi bi-check-circle"></i> A reunião ampla usa o servidor de vídeo da ASPRA (o link é criado sozinho).</div>
                        @else
                            <label class="form-label small">Link da videochamada (Google Meet, Zoom…)</label><input name="link_externo" class="form-control form-control-sm" value="{{ old('link_externo') }}" placeholder="https://meet.google.com/...">
                            <div class="form-text">Enquanto a ASPRA não tiver servidor de vídeo próprio. Presença, sala de espera, votação e ata continuam aqui no sistema.</div>
                        @endif
                    </div>
                    <div class="col-12"><textarea name="pauta" class="form-control form-control-sm" rows="2" maxlength="5000" placeholder="Pauta (opcional)">{{ old('pauta') }}</textarea></div>
                    <div class="col-12 small"><label><input type="checkbox" name="gravacao_permitida" value="1" id="r-grav" @checked(old('gravacao_permitida'))> Permitir pedir gravação durante a reunião (só grava se <b>todos</b> os presentes concordarem na hora)</label>
                        <div class="text-muted r-campo" data-tipos="juridico">No Jurídico, a gravação vem desligada. Marque só se for realmente necessário.</div></div>
                </div>
                <div class="card-footer text-end"><button class="btn btn-sm btn-primary"><i class="bi bi-calendar-plus"></i> Marcar e convidar participantes</button></div>
            </form>
        @endif

        <h5 class="mb-2">Reuniões</h5>
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead class="table-light"><tr><th>Quando</th><th>Reunião</th><th>Tipo</th><th>Participantes</th><th>Situação</th><th></th></tr></thead>
                <tbody>
                @forelse ($lista as $r)
                    <tr>
                        <td class="small">{{ $r->inicio_previsto?->format('d/m/Y H:i') ?? '—' }}</td>
                        <td><b>{{ $r->titulo }}</b>
                            <div class="small text-muted">{{ $r->caso ? 'Caso ' . $r->caso->numero : ($r->unidade?->rotulo() ?? '') }} @if ($r->modo === 'ampla')· ampla @endif · por {{ $r->criador?->name }}</div></td>
                        <td class="small">{{ \App\Models\Reuniao\Reuniao::TIPOS[$r->tipo] }}</td>
                        <td class="small">{{ $r->participantes_count }}</td>
                        <td><span class="badge text-bg-{{ \App\Models\Reuniao\Reuniao::STATUS[$r->status][1] }}">{{ \App\Models\Reuniao\Reuniao::STATUS[$r->status][0] }}</span></td>
                        <td class="text-end text-nowrap">
                            @unless ($r->encerrada())<a href="{{ route('reuniao.sala', $r->codigo) }}" class="btn btn-sm btn-success"><i class="bi bi-camera-video"></i> Entrar</a>@endunless
                            <a href="{{ route('reunioes.show', $r) }}" class="btn btn-sm btn-outline-primary">Abrir</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted small">Nenhuma reunião ainda.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $lista->links() }}
    </div>
    <script>
        (function () {
            const tipo = document.getElementById('r-tipo'); if (!tipo) return;
            const mostrar = () => {
                document.querySelectorAll('.r-campo').forEach((el) => el.classList.toggle('d-none', !el.dataset.tipos.split(' ').includes(tipo.value)));
                const modo = document.getElementById('r-modo'); document.getElementById('r-link').classList.toggle('d-none', modo.value !== 'ampla');
            };
            tipo.addEventListener('change', mostrar); document.getElementById('r-modo').addEventListener('change', mostrar); mostrar();
        })();
    </script>
@endsection
