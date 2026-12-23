@extends('layouts.main')
@section('title', 'Equipe e OAB – Jurídico ASPRA-RN')
@section('content')
@include('juridico._nav')
<div class="container">
    <h4>Equipe do jurídico</h4>
    <p class="text-muted small">
        Os perfis (advogado, estagiário, secretaria jurídica) são dados em
        <a href="{{ route('usuarios.index') }}">Administração → Controle de Acesso</a>, com a autorização do presidente.
        Aqui fica a OAB, que sai na assinatura das peças. Advogados precisam ativar a verificação em duas etapas no perfil.
    </p>

    <div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Nome</th><th>Perfis</th><th>Duas etapas</th><th style="width:22rem">OAB</th></tr></thead>
        <tbody>
        @forelse ($usuarios as $u)
            <tr>
                <td>{{ $u->name }}<div class="small text-muted">{{ $u->email }}</div></td>
                <td class="small">
                    @foreach ($u->roles->whereIn('name', ['advogado', 'estagiario', 'secretaria_juridica']) as $r)
                        <span class="badge text-bg-primary">{{ ['advogado' => 'Advogado(a)', 'estagiario' => 'Estagiário(a)', 'secretaria_juridica' => 'Secretaria jurídica'][$r->name] }}</span>
                    @endforeach
                </td>
                <td class="small">
                    @if ($u->two_factor_confirmed_at)<span class="text-success"><i class="bi bi-shield-check"></i> Ativa</span>
                    @else<span class="text-danger"><i class="bi bi-shield-exclamation"></i> Não ativou</span>@endif
                </td>
                <td>
                    <form method="POST" action="{{ route('juridico.equipe.update', $u) }}" class="d-flex gap-1">@csrf @method('PUT')
                        <input name="oab" value="{{ $u->oab }}" class="form-control form-control-sm" placeholder="Número" maxlength="20" @required($u->ehAdvogado())>
                        <input name="oab_uf" value="{{ $u->oab_uf ?? 'RN' }}" class="form-control form-control-sm" style="width:4rem" maxlength="2">
                        <button class="btn btn-sm btn-outline-primary">Salvar</button>
                    </form>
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
