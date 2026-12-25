@extends('layouts.main')
@section('title', 'Equipe e OAB – Jurídico ASPRA-RN')
@section('content')
@include('juridico._nav')
<div class="container">
    <h4>Equipe do jurídico</h4>
    <p class="text-muted small">
        @if ($podeGerir)
            A coordenação (Coordenador(a) Jurídico(a) e Presidências) inclui e retira aqui advogados, estagiários e a secretaria jurídica.
            Tudo fica na auditoria. O perfil de Coordenador(a) Jurídico(a) só a Presidência dá, em Controle de Acesso.
        @else
            Os perfis do jurídico são dados pela coordenação do Jurídico ou pela Presidência.
        @endif
        A OAB sai na assinatura das peças. Advogados precisam ativar a verificação em duas etapas no perfil.
    </p>

    @if ($link = session('linkAcesso'))
        <div class="alert alert-primary small">
            <strong>Link para {{ $link['nome'] }} criar a senha</strong> (vale 60 minutos). Foi enviado para {{ $link['email'] }}.
            Se o e-mail não chegar, copie e mande pelo WhatsApp. Este link aparece só agora.
            <div class="input-group input-group-sm mt-2">
                <input class="form-control" readonly value="{{ $link['url'] }}" id="linkAcesso">
                <button class="btn btn-primary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('linkAcesso').value); this.textContent='Copiado!'">Copiar</button>
            </div>
        </div>
    @endif

    @if ($podeGerir)
        <div class="card mb-3 border-primary" id="incluir"><div class="card-header fw-semibold text-white" style="background:#0a499c"><i class="bi bi-person-plus"></i> Incluir na equipe</div>
            <div class="card-body">
                <form method="POST" action="{{ route('juridico.equipe.incluir') }}" class="row g-2 align-items-end">@csrf
                    <div class="col-md-3"><label class="form-label small">E-mail da pessoa</label><input name="email" type="email" class="form-control form-control-sm" value="{{ old('email') }}" required></div>
                    <div class="col-md-3"><label class="form-label small">Nome completo <span class="text-muted">(só se ainda não tem conta)</span></label><input name="nome" class="form-control form-control-sm" value="{{ old('nome') }}"></div>
                    <div class="col-md-2"><label class="form-label small">Perfil</label>
                        <select name="perfil" class="form-select form-select-sm">@foreach ($perfis as $k => $v)<option value="{{ $k }}" @selected(old('perfil') === $k)>{{ $v }}</option>@endforeach</select></div>
                    <div class="col-md-2"><label class="form-label small">OAB <span class="text-muted">(advogado)</span></label>
                        <div class="d-flex gap-1"><input name="oab" class="form-control form-control-sm" value="{{ old('oab') }}" placeholder="Número"><input name="oab_uf" value="{{ old('oab_uf', 'RN') }}" class="form-control form-control-sm" style="width:3.5rem" maxlength="2"></div></div>
                    <div class="col-md-2"><button class="btn btn-sm btn-primary w-100"><i class="bi bi-check-lg"></i> Incluir</button></div>
                </form>
                <div class="small text-muted mt-2">Quem ainda não tem conta recebe por e-mail um link para criar a senha.</div>
            </div></div>
    @endif

    <div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Nome</th><th>Perfis</th><th>Duas etapas</th><th style="width:22rem">OAB</th></tr></thead>
        <tbody>
        @forelse ($usuarios as $u)
            <tr>
                <td>{{ $u->name }}<div class="small text-muted">{{ $u->email }}</div></td>
                <td class="small">
                    @if ($u->hasRole('coordenador_juridico'))<span class="badge text-bg-dark">Coordenador(a) Jurídico(a)</span>@endif
                    @foreach ($u->roles->whereIn('name', array_keys($perfis)) as $r)
                        <span class="badge text-bg-primary">{{ $perfis[$r->name] }}
                            @if ($podeGerir && !$u->is(auth()->user()) && (auth()->user()->gestorJuridico() || !$u->hasAnyRole(['presidente', 'presidente_deliberativo', 'admin', 'coordenador_juridico'])))
                                <form method="POST" action="{{ route('juridico.equipe.retirar', [$u, $r->name]) }}" class="d-inline" onsubmit="return confirm('Retirar o perfil {{ $perfis[$r->name] }} de {{ $u->name }}?')">@csrf @method('DELETE')
                                    <button class="btn btn-link p-0 text-white" title="Retirar este perfil" style="font-size:.8rem;line-height:1"><i class="bi bi-x-circle"></i></button></form>
                            @endif
                        </span>
                    @endforeach
                </td>
                <td class="small">
                    @if ($u->two_factor_confirmed_at)<span class="text-success"><i class="bi bi-shield-check"></i> Ativa</span>
                    @else<span class="text-danger"><i class="bi bi-shield-exclamation"></i> Não ativou</span>@endif
                </td>
                <td>
                    @if ($u->hasAnyRole(array_keys($perfis)))
                    <form method="POST" action="{{ route('juridico.equipe.update', $u) }}" class="d-flex gap-1">@csrf @method('PUT')
                        <input name="oab" value="{{ $u->oab }}" class="form-control form-control-sm" placeholder="Número" maxlength="20" @required($u->ehAdvogado())>
                        <input name="oab_uf" value="{{ $u->oab_uf ?? 'RN' }}" class="form-control form-control-sm" style="width:4rem" maxlength="2">
                        <button class="btn btn-sm btn-outline-primary">Salvar</button>
                    </form>
                    @endif
                    @if ($u->oab)<div class="small text-muted mt-1">Sai assim: {{ $u->oabFormatada() }}</div>@endif
                </td>
            </tr>
        @empty
            <tr><td colspan="4" class="text-muted text-center py-3">Ninguém com perfil do jurídico ainda.</td></tr>
        @endforelse
        </tbody>
    </table></div></div>
</div>
@endsection
