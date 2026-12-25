@extends('layouts.main')

@section('title', 'ASPRA-RN - Transmissões')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4">
        <h3><i class="bi bi-broadcast"></i> Transmissões ao vivo</h3>
        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
        <div class="alert alert-light border small">
            <b>Como funciona:</b> crie a transmissão no YouTube como <b>"Não listado"</b> (ou em outra plataforma) pelo celular ou computador e cole o link aqui.
            A plataforma ajusta a qualidade à internet de cada associado (até 144p no interior com internet fraca) e guarda a gravação.
            Os associados assistem pela Minha Página, e o sistema registra a lista de presença. Em "aberta", qualquer pessoa assiste pelo link público.
        </div>
        @foreach ($lista->prepend(new \App\Models\Video\Transmissao(['tipo' => 'assembleia', 'publico' => 'associados', 'lista_presenca' => true, 'inicio_previsto' => now()->addDay()->setTime(9, 0)])) as $t)
            <form method="POST" action="{{ $t->exists ? route('transmissoes.update', $t) : route('transmissoes.store') }}" class="card shadow-sm mb-3">@csrf @if ($t->exists) @method('PUT') @endif
                <div class="card-header d-flex justify-content-between align-items-center" @unless ($t->exists) style="background:#0a499c;color:#fff" @endunless>
                    <b>{{ $t->exists ? $t->titulo : 'Nova transmissão' }}</b>
                    @if ($t->exists)<span><span class="badge text-bg-{{ \App\Models\Video\Transmissao::STATUS[$t->status][1] }}">{{ \App\Models\Video\Transmissao::STATUS[$t->status][0] }}</span> <span class="small">{{ $t->presencas_count }} presença(s)</span></span>@endif
                </div>
                <div class="card-body row g-2">
                    <div class="col-md-5"><label class="form-label small">Título</label><input name="titulo" class="form-control form-control-sm" required maxlength="200" value="{{ $t->titulo }}" placeholder="Ex.: Assembleia Geral Ordinária"></div>
                    <div class="col-md-2"><label class="form-label small">Tipo</label><select name="tipo" class="form-select form-select-sm">@foreach (\App\Models\Video\Transmissao::TIPOS as $k => $n)<option value="{{ $k }}" @selected($t->tipo === $k)>{{ $n }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label small">Início</label><input type="datetime-local" name="inicio_previsto" class="form-control form-control-sm" required value="{{ $t->inicio_previsto?->format('Y-m-d\TH:i') }}"></div>
                    <div class="col-md-2"><label class="form-label small">Quem assiste</label><select name="publico" class="form-select form-select-sm"><option value="associados" @selected($t->publico === 'associados')>Só associados</option><option value="aberto" @selected($t->publico === 'aberto')>Aberta ao público</option></select></div>
                    <div class="col-md-5"><label class="form-label small">Link da transmissão ao vivo</label><input name="link_ao_vivo" type="url" class="form-control form-control-sm" value="{{ $t->link_ao_vivo }}" placeholder="https://youtube.com/live/..."></div>
                    <div class="col-md-5"><label class="form-label small">Link da gravação (se for outro)</label><input name="link_gravacao" type="url" class="form-control form-control-sm" value="{{ $t->link_gravacao }}"></div>
                    @if ($t->exists)<div class="col-md-2"><label class="form-label small">Situação</label><select name="status" class="form-select form-select-sm">@foreach (\App\Models\Video\Transmissao::STATUS as $k => [$n])<option value="{{ $k }}" @selected($t->status === $k)>{{ $n }}</option>@endforeach</select></div>@endif
                    <div class="col-12"><input name="descricao" class="form-control form-control-sm" maxlength="3000" value="{{ $t->descricao }}" placeholder="Pauta / descrição (opcional)"></div>
                    <div class="col-12 small"><label><input type="checkbox" name="lista_presenca" value="1" @checked($t->lista_presenca)> Registrar lista de presença (o associado é avisado antes de entrar e recebe um código) e permitir votações</label></div>
                </div>
                <div class="card-footer d-flex flex-wrap gap-2 justify-content-end">
                    @if ($t->exists)
                        @if ($t->publico === 'aberto')<span class="small text-muted me-auto">Link público: {{ route('transmissao.publica', $t) }}</span>@endif
                        <a href="{{ route('transmissoes.painel', $t) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-check2-square"></i> Painel ao vivo e votações</a>
                        <a href="{{ route('transmissoes.relatorio', $t) }}" target="_blank" class="btn btn-sm btn-outline-secondary">Relatório final</a>
                        <a href="{{ route('transmissoes.presencas', $t) }}" class="btn btn-sm btn-outline-secondary">Planilha</a>
                        <button form="avisar-{{ $t->id }}" class="btn btn-sm btn-outline-primary">Avisar os associados</button>
                    @endif
                    <button class="btn btn-sm btn-primary">{{ $t->exists ? 'Salvar' : 'Criar transmissão' }}</button>
                </div>
            </form>
            @if ($t->exists)<form id="avisar-{{ $t->id }}" method="POST" action="{{ route('transmissoes.avisar', $t) }}" onsubmit="return confirm('Enviar aviso desta transmissão a todos os associados?')">@csrf</form>@endif
        @endforeach
    </div>
@endsection
