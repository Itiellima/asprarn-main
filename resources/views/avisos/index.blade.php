@extends('layouts.main')

@section('title', 'ASPRA-RN - Avisos aos associados')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4" style="max-width: 1100px">
        <h3>Avisos e divulgações aos associados</h3>
        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
        <div class="row g-2 mb-3 text-center">
            @foreach ([['Associados ativos', $totais['ativos'], 'bi-people'], ['Recebem por WhatsApp', $totais['whatsapp'], 'bi-whatsapp'], ['Recebem por e-mail', $totais['email'], 'bi-envelope'], ['Aceitam divulgações', $totais['divulgacoes'], 'bi-megaphone']] as [$r, $v, $i])
                <div class="col-6 col-md-3"><div class="card shadow-sm"><div class="card-body py-2"><i class="bi {{ $i }} text-primary"></i> <b class="fs-4">{{ $v }}</b><div class="small text-muted">{{ $r }}</div></div></div></div>
            @endforeach
        </div>
        <form method="POST" action="{{ route('avisos.enviar') }}" class="card shadow-sm mb-4">@csrf
            <div class="card-header" style="background:#0a499c;color:#fff">Novo aviso</div>
            <div class="card-body row g-3">
                <div class="col-md-8"><label class="form-label">Título</label><input name="titulo" class="form-control" required maxlength="250" value="{{ old('titulo') }}"></div>
                <div class="col-md-4"><label class="form-label">Tipo</label><select name="tipo" class="form-select">@foreach (\App\Models\Notificacao::TIPOS as $k => $v)<option value="{{ $k }}" @selected(old('tipo') === $k)>{{ $v }}</option>@endforeach</select></div>
                <div class="col-12"><label class="form-label">Mensagem</label><textarea name="mensagem" rows="4" class="form-control" required maxlength="3000">{{ old('mensagem') }}</textarea></div>
                <div class="col-md-4"><label class="form-label">Para quem</label><select name="alcance" class="form-select" id="alcance"><option value="todos">Todos os associados ativos</option><option value="regional">Uma regional</option><option value="um">Um associado</option></select></div>
                <div class="col-md-4"><label class="form-label">Regional</label><select name="regional_id" class="form-select"><option value="">—</option>@foreach ($regionais as $rg)<option value="{{ $rg->id }}">{{ $rg->nome }}</option>@endforeach</select></div>
                <div class="col-md-4"><label class="form-label">Nº do associado (id)</label><input name="associado_id" type="number" class="form-control" value="{{ old('associado_id') }}"></div>
                <div class="col-12"><label class="form-label">Link (opcional)</label><input name="link" type="url" class="form-control" placeholder="https://..." value="{{ old('link') }}"></div>
            </div>
            <div class="card-footer d-flex justify-content-between align-items-center">
                <span class="small text-muted">Aparece na hora na Minha Página. WhatsApp e e-mail só para quem deixou marcado; divulgação só para quem aceita divulgações. O WhatsApp sai com intervalo de {{ \App\Services\Avisos\AvisoService::SEGUNDOS_ENTRE_WHATSAPP }} s entre mensagens.</span>
                <button class="btn btn-primary" onclick="return confirm('Enviar este aviso?')">Enviar</button>
            </div>
        </form>
        <h5>Enviados</h5>
        <table class="table table-sm bg-white shadow-sm">
            <thead><tr><th>Quando</th><th>Título</th><th>Tipo</th><th class="text-end">Associados</th><th class="text-end">WhatsApp</th><th class="text-end">E-mail</th></tr></thead>
            <tbody>
                @forelse ($enviados as $e)
                    <tr><td>{{ \Illuminate\Support\Carbon::parse($e->em)->format('d/m/Y H:i') }}</td><td>{{ $e->titulo }}</td><td>{{ \App\Models\Notificacao::TIPOS[$e->tipo] ?? $e->tipo }}</td><td class="text-end">{{ $e->total }}</td><td class="text-end">{{ $e->por_whatsapp }}</td><td class="text-end">{{ $e->por_email }}</td></tr>
                @empty
                    <tr><td colspan="6" class="text-muted">Nenhum aviso enviado ainda.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
