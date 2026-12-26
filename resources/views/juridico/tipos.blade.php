@extends('layouts.main')
@section('title', 'Tipos de caso – Jurídico ASPRA-RN')
@php
    $txtPerg = fn ($t) => collect($t?->perguntas ?? [])->map(fn ($p) => implode(' | ', array_filter([$p['texto'], $p['tipo'], ($p['obrigatoria'] ?? false) ? 'sim' : 'não', implode('; ', $p['opcoes'] ?? [])], fn ($v) => $v !== '')))->join("\n");
@endphp
@section('content')
@include('juridico._nav')
<div class="container">
    <h4>Tipos de caso</h4>
    <p class="text-muted small">Cada tipo define as perguntas do link de triagem e a lista de documentos exigidos.
        Perguntas: uma por linha, no formato <code>pergunta | tipo | obrigatória | opções</code>. Tipos: texto, sim_nao, data, opcoes (opções separadas por ponto e vírgula).</p>
    @foreach ($tipos as $t)
        <details class="acao"><summary>{{ $t->nome }} <span class="text-muted fw-normal small">· {{ \App\Models\Juridico\TipoCaso::CATEGORIAS[$t->categoria] ?? $t->categoria }}{{ $t->ativo ? '' : ' · desativado' }}</span></summary>
            @include('juridico._tipo_form', ['t' => $t])
        </details>
    @endforeach
    <h5 class="mt-4">Novo tipo</h5>
    <div class="card"><div class="card-body">@include('juridico._tipo_form', ['t' => null])</div></div>
</div>
@endsection
