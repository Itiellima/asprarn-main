@extends('layouts.main')

@section('title', 'ASPRA-RN - Importar folha de consignações')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4" style="max-width: 760px">
        <a href="{{ route('folhas.index') }}" class="btn btn-link px-0 mb-2"><i class="bi bi-arrow-left"></i> Folhas importadas</a>

        @if (session('error')) <div class="alert alert-danger">{{ session('error') }}</div> @endif

        <div class="card shadow-sm">
            <div class="card-header"><strong>Importar folha de consignações do mês</strong></div>
            <div class="card-body">
                <p class="small text-muted">
                    Envie as planilhas que o Consig gera para a ASPRA, do jeito que vêm, sem editar.
                    Nada é lançado agora: o sistema mostra a conferência e só gera os pagamentos quando alguém confirmar.
                </p>

                <form action="{{ route('folhas.store') }}" method="POST" enctype="multipart/form-data">
                    @csrf

                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="detalhada">1. Planilha detalhada (obrigatória)</label>
                        <input type="file" name="detalhada" id="detalhada" accept=".xlsx,.csv"
                            class="form-control @error('detalhada') is-invalid @enderror" required>
                        <div class="form-text">Arquivo <code>relatorio_pagamento_677_MM_AAAA...xlsx</code>: uma linha por desconto, com nome, CPF, matrícula e valor.</div>
                        @error('detalhada') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="resumo">2. Resumo por secretaria (recomendado)</label>
                        <input type="file" name="resumo" id="resumo" accept=".xlsx,.csv"
                            class="form-control @error('resumo') is-invalid @enderror">
                        <div class="form-text">Arquivo <code>relatorio_pagamento_por_secretaria_677_MM_AAAA.xlsx</code>: traz a retenção do governo (coluna FUNDEB) e o líquido.</div>
                        @error('resumo') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="observacao">Observação</label>
                        <textarea name="observacao" id="observacao" rows="2" maxlength="1000" class="form-control">{{ old('observacao') }}</textarea>
                    </div>

                    <button class="btn btn-primary"><i class="bi bi-upload me-1"></i> Importar para conferência</button>
                </form>
            </div>
        </div>
    </div>
@endsection
