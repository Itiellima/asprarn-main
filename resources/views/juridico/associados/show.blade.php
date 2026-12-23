@extends('layouts.main')
@section('title', $a->nome . ' – Jurídico ASPRA-RN')
@section('content')
@include('juridico._nav')
<div class="container">
    <div class="d-flex justify-content-between align-items-start mb-3">
        <div><div class="small text-muted"><a href="{{ route('juridico.associados.index') }}">Associados</a></div><h4 class="mb-0">{{ $a->nome }}</h4>
            <div class="small text-muted">Somente leitura · esta consulta fica registrada na auditoria</div>
            @if ($a->desfiliado_em)<span class="badge text-bg-danger mt-1">Desfiliado em {{ $a->desfiliado_em->format('d/m/Y') }}</span>@endif</div>
        <a href="{{ route('juridico.casos.create', ['associado' => $a->id]) }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Abrir caso</a>
    </div>
    <div class="row g-3">
        <div class="col-lg-7"><div class="card"><div class="card-body"><dl class="row mb-0">
            @foreach ([
                'CPF' => $a->cpfFormatado(), 'RG' => trim($a->rg . ' ' . $a->org_expedidor), 'Nascimento' => $a->dt_nasc ? \Illuminate\Support\Carbon::parse($a->dt_nasc)->format('d/m/Y') : null,
                'Estado civil' => $a->estado_civil, 'Pai' => $a->nome_pai, 'Mãe' => $a->nome_mae, 'Escolaridade' => $a->grau_instrucao,
                'Nome de guerra' => $a->nome_guerra, 'Graduação' => $a->graduacao, 'Nº de praça' => $a->nmr_praca, 'Matrícula' => $a->matricula,
                'OPM' => $a->opm, 'Regional' => $a->regional?->nome, 'Situação na ASPRA' => $a->situacaoDescricao(), 'Filiado desde' => $a->dt_inclusao?->format('d/m/Y'),
                'Endereço' => $a->enderecoCompleto(), 'Celular' => $a->contato?->tel_celular, 'Telefone' => $a->contato?->tel_residencial, 'E-mail' => $a->contato?->email,
            ] as $rot => $val)
                <dt class="col-sm-4 small text-muted">{{ $rot }}</dt><dd class="col-sm-8">{{ $val ?: '—' }}</dd>
            @endforeach
        </dl></div></div></div>
        <div class="col-lg-5"><div class="card"><div class="card-header fw-semibold">Casos no jurídico</div>
            <ul class="list-group list-group-flush">
                @forelse ($casos as $c)
                    <a class="list-group-item list-group-item-action" href="{{ route('juridico.casos.show', $c) }}"><span class="badge text-bg-{{ $c->etapaCor() }} float-end">{{ $c->etapaDescricao() }}</span>
                        <div class="fw-semibold">{{ $c->numero }}</div><div class="small">{{ $c->titulo }}</div></a>
                @empty
                    <li class="list-group-item text-muted">Nenhum caso.</li>
                @endforelse
            </ul></div></div>
    </div>
</div>
@endsection
