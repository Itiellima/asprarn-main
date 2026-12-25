@extends('layouts.main')

@section('title', 'ASPRA-RN - Documentos para assinar')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <a href="{{ route('protocolo.index') }}" class="small"><i class="bi bi-arrow-left"></i> Protocolo</a>
        <h3 class="mt-2 mb-1">Documentos para assinar</h3>
        <p class="text-muted small">Os rascunhos dos seus setores e os documentos em que pediram a sua assinatura. Marque os que vai assinar e confirme uma vez com a sua senha (assinatura em bloco).
            Abra cada documento antes, para conferir o texto.</p>

        <form method="POST" action="{{ route('protocolo.assinarEmBloco') }}" onsubmit="return confirm('Assinar os documentos marcados?')">
            @csrf
            <div class="card shadow-sm mb-3">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 small">
                        <thead class="table-light"><tr>
                            <th style="width:36px"><input type="checkbox" class="form-check-input" onclick="document.querySelectorAll('.marca').forEach(c => c.checked = this.checked)" title="Marcar todos"></th>
                            <th>Documento</th><th>Processo</th><th>Origem</th><th></th>
                        </tr></thead>
                        <tbody>
                            @forelse ($itens as $i)
                                @php $d = $i['doc']; @endphp
                                <tr>
                                    <td><input type="checkbox" class="form-check-input marca" name="documentos[]" value="{{ $d->id }}"></td>
                                    <td><strong>{{ $d->especieDescricao() }}</strong> – {{ $d->titulo }}<div class="text-muted">nº {{ $d->numeroDocumento() }} · {{ $d->assinaturas()->count() }} assinatura(s)</div></td>
                                    <td><a href="{{ route('protocolo.show', $d->processo) }}">{{ $d->processo->numero }}</a><div class="text-muted">{{ $d->processo->assunto }}</div></td>
                                    <td>
                                        @if ($i['pedido'])
                                            <span class="badge bg-primary">pedido por {{ $i['pedido']->solicitante?->name }}</span>
                                            @if ($i['pedido']->cargo)<div class="text-muted">como {{ $i['pedido']->cargo }}</div>@endif
                                            @if ($i['pedido']->mensagem)<div class="text-muted fst-italic">"{{ $i['pedido']->mensagem }}"</div>@endif
                                        @else
                                            <span class="badge bg-light text-dark border">rascunho do setor {{ $d->unidade?->sigla }}</span>
                                        @endif
                                    </td>
                                    <td><a href="{{ route('protocolo.documentos.show', $d) }}" target="_blank" class="btn btn-sm btn-outline-secondary">Ler</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-4">Nenhum documento esperando a sua assinatura.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if ($itens->isNotEmpty())
                <div class="card shadow-sm" style="max-width: 560px">
                    <div class="card-body row g-2">
                        <div class="col-12"><input name="cargo" class="form-control form-control-sm" maxlength="120" placeholder="Seu cargo (ex.: Presidente Executivo)"></div>
                        <div class="col-8"><input type="password" name="senha" class="form-control form-control-sm" required autocomplete="current-password" placeholder="Sua senha"></div>
                        <div class="col-4"><button class="btn btn-success btn-sm w-100"><i class="bi bi-pen me-1"></i> Assinar marcados</button></div>
                    </div>
                </div>
            @endif
        </form>
    </div>
@endsection
