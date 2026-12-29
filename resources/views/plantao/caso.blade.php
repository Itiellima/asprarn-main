@extends('layouts.main')

@section('title', 'ASPRA-RN - Caso do plantão ' . $caso->numero)

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-3" style="max-width: 980px">
        <a href="{{ route('plantao.index') }}" class="small">&larr; Plantão</a>
        <h3 class="mt-1">{{ $caso->numero }} @if ($caso->urgente)<span class="badge bg-danger fs-6">urgente</span>@endif</h3>
        <div class="card shadow-sm mb-3">
            <div class="card-body row g-2 small">
                <div class="col-md-4"><span class="text-muted">Atendido</span><br><b>{{ $caso->nome }}</b>@if ($caso->associado_id) <span class="badge bg-primary">associado</span>@endif
                    @if ($caso->cpf)<br>CPF ***.{{ substr($caso->cpf, 3, 3) }}.{{ substr($caso->cpf, 6, 3) }}-**@endif @if ($caso->telefone)<br>{{ $caso->telefone }}@endif</div>
                <div class="col-md-4"><span class="text-muted">Canal e hora</span><br>{{ $caso->canalNome() }}<br>{{ $caso->atendido_em->format('d/m/Y H:i') }}</div>
                <div class="col-md-4"><span class="text-muted">Atendido por</span><br>{{ $caso->atendente?->name ?? '—' }}</div>
                <div class="col-12"><span class="text-muted">Assunto</span><br><b>{{ $caso->assunto }}</b></div>
                @if ($caso->relato)<div class="col-md-6"><span class="text-muted">Relato</span><div style="white-space:pre-wrap">{{ $caso->relato }}</div></div>@endif
                @if ($caso->providencias)<div class="col-md-6"><span class="text-muted">Providências no plantão</span><div style="white-space:pre-wrap">{{ $caso->providencias }}</div></div>@endif
            </div>
        </div>

        @if ($caso->status === 'distribuido')
            <div class="alert alert-success">
                Distribuído em {{ $caso->distribuido_em->format('d/m/Y H:i') }} por {{ $caso->distribuidor?->name }} para
                @if ($caso->destino_tipo === 'advogado')
                    o(a) advogado(a) <b>{{ $caso->advogado?->name }}</b>@if ($caso->juridico_caso_id && \Illuminate\Support\Facades\Route::has('juridico.casos.show')) – <a href="{{ route('juridico.casos.show', $caso->juridico_caso_id) }}">abrir o caso no Jurídico</a>@endif.
                @else
                    o setor <b>{{ $caso->setor?->sigla }} – {{ $caso->setor?->nome }}</b>@if ($caso->protocolo_processo_id) – <a href="{{ route('protocolo.show', \App\Models\ProtocoloProcesso::find($caso->protocolo_processo_id)) }}">abrir o processo no Protocolo</a>@endif.
                @endif
                @if ($caso->despacho)<br><span class="small">Despacho: {{ $caso->despacho }}</span>@endif
            </div>
        @elseif ($caso->status === 'arquivado')
            <div class="alert alert-secondary">Arquivado sem distribuir por {{ $caso->distribuidor?->name }} em {{ $caso->distribuido_em?->format('d/m/Y H:i') }}. Motivo: {{ $caso->despacho }}</div>
        @elseif ($gerencia)
            <form method="POST" action="{{ route('plantao.distribuir', $caso) }}" class="card shadow-sm mb-3 border-primary">@csrf
                <div class="card-header bg-primary text-white"><strong>Distribuir</strong></div>
                <div class="card-body row g-2">
                    <div class="col-12">
                        <label class="me-3"><input type="radio" name="destino_tipo" value="advogado" @checked(old('destino_tipo', 'advogado') === 'advogado') onchange="document.getElementById('dAdv').hidden=false;document.getElementById('dSet').hidden=true"> Para um advogado (abre caso no Jurídico)</label>
                        <label><input type="radio" name="destino_tipo" value="setor" @checked(old('destino_tipo') === 'setor') onchange="document.getElementById('dAdv').hidden=true;document.getElementById('dSet').hidden=false"> Para um setor (abre processo no Protocolo)</label>
                    </div>
                    <div id="dAdv" class="col-12 row g-2 m-0 p-0" @if (old('destino_tipo') === 'setor') hidden @endif>
                        <div class="col-md-6"><select name="advogado_id" class="form-select form-select-sm"><option value="">Advogado…</option>@foreach ($advogados as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
                        <div class="col-md-6"><select name="tipo_caso_id" class="form-select form-select-sm">@foreach ($tiposCaso as $t)<option value="{{ $t->id }}" @selected($t->categoria === 'consultiva')>{{ $t->nome }}</option>@endforeach</select></div>
                    </div>
                    <div id="dSet" class="col-md-6" @if (old('destino_tipo') !== 'setor') hidden @endif>
                        <select name="setor_id" class="form-select form-select-sm"><option value="">Setor…</option>@foreach ($setores as $s)<option value="{{ $s->id }}">{{ $s->sigla }} – {{ $s->nome }}</option>@endforeach</select>
                    </div>
                    <div class="col-12"><textarea name="despacho" rows="2" class="form-control form-control-sm" maxlength="2000" placeholder="Despacho (opcional): o que o advogado ou o setor deve fazer">{{ old('despacho') }}</textarea></div>
                </div>
                <div class="card-footer text-end"><button class="btn btn-primary btn-sm">Distribuir</button></div>
            </form>
            <form method="POST" action="{{ route('plantao.arquivar', $caso) }}" class="d-flex gap-2 small">@csrf
                <input name="motivo" class="form-control form-control-sm" maxlength="500" required placeholder="Não precisa de providência? Motivo para arquivar sem distribuir">
                <button class="btn btn-outline-secondary btn-sm text-nowrap">Arquivar</button>
            </form>
        @else
            <div class="alert alert-warning small">Aguardando a distribuição pela Presidência, Diretoria Administrativa ou Coordenação Jurídica.</div>
        @endif
    </div>
@endsection
