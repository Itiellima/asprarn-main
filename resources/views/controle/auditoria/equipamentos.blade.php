@extends('layouts.main')

@section('title', 'ASPRA-RN - Equipamentos com nome')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4">
        <a href="{{ route('auditoria.acessos') }}" class="small">&larr; Acessos ao sistema</a>
        <h3 class="mt-1 mb-0">Equipamentos com nome</h3>
        <p class="small text-muted">
            Para dar nome: em <strong>Acessos ao sistema</strong>, clique em "Dar nome" no acesso feito pelo aparelho (ou "Dar nome ao IP").
            O aparelho é reconhecido pelo navegador: se a pessoa usar outro navegador, uma janela anônima ou limpar os dados do navegador, o acesso sai como "sem nome" e é só dar o nome de novo.
            O IP sozinho não separa o computador do celular quando os dois usam a mesma internet (o Wi-Fi da sede, por exemplo); por isso o nome do aparelho é o que vale para saber se foi pelo equipamento da ASPRA.
        </p>
        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light"><tr><th>Tipo</th><th>Nome</th><th>De quem</th><th>Quem já entrou por ele</th><th>Último acesso</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($lista as $e)
                        <tr class="{{ $e->ativo ? '' : 'text-muted' }}">
                            <td class="small text-nowrap"><i class="bi {{ $e->tipo === 'ip' ? 'bi-router' : 'bi-pc-display' }}"></i> {{ $e->tipo === 'ip' ? 'IP ' . $e->ip : 'Aparelho' }}</td>
                            <td>
                                <form method="POST" action="{{ route('auditoria.equipamentos.update', $e) }}" class="d-flex flex-wrap gap-1 align-items-center">@csrf @method('PUT')
                                    <input name="nome" value="{{ $e->nome }}" class="form-control form-control-sm" style="max-width:230px" maxlength="120" required>
                                    <select name="da_aspra" class="form-select form-select-sm" style="max-width:130px">
                                        <option value="1" @selected($e->da_aspra)>Da ASPRA</option>
                                        <option value="0" @selected(!$e->da_aspra)>Pessoal</option>
                                    </select>
                                    <input name="observacao" value="{{ $e->observacao }}" class="form-control form-control-sm" style="max-width:200px" maxlength="255" placeholder="Observação (opcional)">
                                    <button class="btn btn-outline-primary btn-sm">Salvar</button>
                                </form>
                                @unless ($e->ativo) <span class="badge bg-secondary mt-1">Não reconhecido nos próximos acessos</span> @endunless
                            </td>
                            <td class="small">{{ $e->da_aspra ? 'ASPRA' : 'Pessoal' }}<br><span class="text-muted">nomeado por {{ $e->cadastradoPor?->name ?? '—' }}</span></td>
                            <td class="small">{{ $e->quem ?: '—' }}</td>
                            <td class="small text-nowrap">{{ $e->ultimo ? \Illuminate\Support\Carbon::parse($e->ultimo)->format('d/m/Y H:i') : '—' }}</td>
                            <td>
                                <form method="POST" action="{{ route('auditoria.equipamentos.ativar', $e) }}">@csrf
                                    <button class="btn btn-sm {{ $e->ativo ? 'btn-outline-secondary' : 'btn-outline-success' }}">{{ $e->ativo ? 'Deixar de reconhecer' : 'Voltar a reconhecer' }}</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Nenhum equipamento com nome ainda. Dê o nome em Acessos ao sistema.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
