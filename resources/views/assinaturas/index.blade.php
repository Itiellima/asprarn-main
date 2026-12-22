@extends('layouts.main')

@section('title', 'ASPRA-RN - Assinaturas de documentos')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div>
                <h3 class="mb-1">Assinaturas de documentos</h3>
                <p class="text-muted small mb-0">
                    Envie um PDF para assinatura pela <strong>RUK</strong> (e-mail ou WhatsApp, com ou sem certificado digital) ou pelo
                    <strong>gov.br</strong> (cada pessoa assina no assinador do gov.br e envia o PDF de volta). O documento assinado fica guardado aqui.
                </p>
            </div>
            <a href="{{ route('assinaturas.create') }}" class="btn btn-primary"><i class="bi bi-file-earmark-plus me-1"></i> Novo documento</a>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <div class="card shadow-sm h-100 {{ $rukConfigurada ? 'border-success' : 'border-warning' }}">
                    <div class="card-body small d-flex justify-content-between align-items-center gap-2">
                        <div>
                            <strong>Integração com a RUK:</strong>
                            @if ($rukConfigurada)
                                <span class="text-success">chave configurada no servidor.</span>
                                O sistema consulta a RUK a cada 15 minutos.
                            @else
                                <span class="text-warning">sem chave.</span> O desenvolvedor coloca a chave em <code>RUK_SIGN_API_KEY</code> no <code>.env</code> do servidor.
                            @endif
                        </div>
                        @if ($rukConfigurada)
                            <form action="{{ route('assinaturas.testarConexao') }}" method="POST">
                                @csrf
                                <button class="btn btn-outline-success btn-sm text-nowrap">Testar conexão</button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card shadow-sm h-100">
                    <div class="card-body small">
                        <strong>Para você assinar agora (gov.br):</strong>
                        @if ($minhasPendentes->isEmpty())
                            nada pendente.
                        @else
                            <a href="{{ route('assinaturas.minhas') }}">{{ $minhasPendentes->count() }} documento(s)</a>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="mb-2">
            <div class="btn-group btn-group-sm">
                <a href="{{ route('assinaturas.index') }}" class="btn btn-outline-secondary {{ request('status') ? '' : 'active' }}">Todos</a>
                @foreach (\App\Models\AssinaturaDocumento::STATUS as $chave => [$rotulo, $cor])
                    <a href="{{ route('assinaturas.index', ['status' => $chave]) }}" class="btn btn-outline-secondary {{ request('status') === $chave ? 'active' : '' }}">{{ $rotulo }}</a>
                @endforeach
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Documento</th>
                            <th>Por</th>
                            <th>Signatários</th>
                            <th>Situação</th>
                            <th>Enviado</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($documentos as $d)
                            <tr>
                                <td>
                                    <strong>{{ $d->titulo }}</strong>
                                    <div class="small text-muted">criado por {{ $d->criador?->name }} em {{ $d->created_at->format('d/m/Y') }}</div>
                                </td>
                                <td class="small">{{ $d->provedor === 'ruk' ? 'RUK' : 'gov.br' }}</td>
                                <td class="small">
                                    {{ $d->signatarios->whereNotNull('assinado_em')->count() }} de {{ $d->signatarios->count() }} assinaram
                                </td>
                                <td><span class="badge bg-{{ $d->statusCor() }}">{{ $d->statusDescricao() }}</span></td>
                                <td class="small">{{ $d->enviado_em?->format('d/m/Y H:i') ?? '—' }}</td>
                                <td class="text-end"><a href="{{ route('assinaturas.show', $d) }}" class="btn btn-sm btn-outline-primary">Abrir</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">Nenhum documento ainda.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $documentos->links('pagination::bootstrap-5') }}</div>
    </div>
@endsection
