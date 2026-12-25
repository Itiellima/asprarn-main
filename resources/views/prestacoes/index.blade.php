@extends('layouts.main')

@section('title', 'ASPRA-RN - Prestação de contas')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    @php $real = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.'); @endphp

    <div class="container py-4">
        <h3 class="mb-1">Prestação de contas ao Conselho Fiscal</h3>
        <p class="text-muted small mb-3">
            Todo mês a tesouraria prepara e envia; cada conselheiro analisa, pode pedir esclarecimentos, vota e assina com a própria senha.
            Enviado o mês, os lançamentos dele ficam travados no financeiro.
        </p>
        @hasanyrole('presidente|presidente_deliberativo|financeiro')
            <a href="{{ route('transparencia.config.index') }}" class="btn btn-sm btn-outline-primary mb-3"><i class="bi bi-megaphone"></i> Transparência: divulgação aos associados, períodos e decisões do Conselho Deliberativo e da Assembleia Geral</a>
        @endhasanyrole


        <div class="row g-4">
            <div class="col-lg-8">
                <div class="card shadow-sm">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Mês</th>
                                    <th class="text-end">Receitas</th>
                                    <th class="text-end">Despesas</th>
                                    <th class="text-end">Saldo final</th>
                                    <th>Situação</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($prestacoes as $p)
                                    <tr>
                                        <td class="fw-semibold">{{ ucfirst($p->competenciaDescricao()) }}</td>
                                        <td class="text-end text-success text-nowrap">{{ $real($p->receitas) }}</td>
                                        <td class="text-end text-danger text-nowrap">{{ $real($p->despesas) }}</td>
                                        <td class="text-end text-nowrap">{{ $real($p->saldo_final) }}</td>
                                        <td>
                                            <span class="badge bg-{{ $p->statusCor() }}">{{ $p->statusDescricao() }}</span>
                                            @if ($p->emAnalise())
                                                <div class="small text-muted">{{ $p->votos_count }} de {{ $p->qtd_conselheiros }} voto(s)</div>
                                            @endif
                                        </td>
                                        <td class="text-end"><a href="{{ route('prestacoes.show', $p) }}" class="btn btn-sm btn-outline-primary">Abrir</a></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center text-muted py-5">Nenhuma prestação de contas ainda.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="mt-3">{{ $prestacoes->links('pagination::bootstrap-5') }}</div>
            </div>

            <div class="col-lg-4">
                @if ($ehTesouraria)
                    <div class="card shadow-sm mb-4">
                        <div class="card-header"><strong>Preparar prestação do mês</strong></div>
                        <div class="card-body">
                            <form action="{{ route('prestacoes.preparar') }}" method="POST">
                                @csrf
                                <label class="form-label small" for="competencia">Mês</label>
                                <input type="month" name="competencia" id="competencia" value="{{ $sugestao }}" max="{{ now()->format('Y-m') }}" class="form-control mb-2" required>
                                <label class="form-label small" for="nota">Nota da tesouraria (opcional)</label>
                                <textarea name="nota_tesouraria" id="nota" rows="3" maxlength="3000" class="form-control mb-3"
                                    placeholder="Explique o que for fora do comum no mês"></textarea>
                                <button class="btn btn-primary w-100">Preparar</button>
                            </form>
                            <div class="small text-muted mt-2">Nada vai para o Conselho ainda: você confere os números antes de enviar.</div>
                        </div>
                    </div>
                @endif

                <div class="card shadow-sm">
                    <div class="card-header"><strong>Conselho Fiscal</strong></div>
                    <ul class="list-group list-group-flush">
                        @forelse ($conselheiros as $c)
                            <li class="list-group-item small"><i class="bi bi-person-check me-1"></i>{{ $c->name }}</li>
                        @empty
                            <li class="list-group-item small text-danger">
                                Nenhum conselheiro cadastrado. Dê o perfil <strong>conselho_fiscal</strong> aos conselheiros em Controle de Acesso.
                            </li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </div>
    </div>
@endsection
