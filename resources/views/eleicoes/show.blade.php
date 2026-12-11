@extends('layouts.main')

@section('title', 'ASPRA-RN - ' . $eleicao->titulo)

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">

        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
            <div>
                <a href="{{ route('eleicoes.index') }}" class="small text-decoration-none">&larr; Eleições</a>
                <h3 class="mb-0">{{ $eleicao->titulo }}</h3>
                <span class="text-muted">
                    Cargo: {{ $eleicao->cargo }} ·
                    {{ $eleicao->inicio->format('d/m/Y H:i') }} até {{ $eleicao->fim->format('d/m/Y H:i') }}
                </span>
            </div>
            <span class="badge fs-6 {{ $eleicao->cancelada() ? 'bg-danger' : ($eleicao->apurada() ? 'bg-primary' : ($eleicao->emRascunho() ? 'bg-secondary' : 'bg-success')) }}">
                {{ $eleicao->situacaoDescricao() }}
            </span>
        </div>

        {{-- ================= RASCUNHO: edição ================= --}}
        @if ($eleicao->emRascunho())
            <div class="row g-4">
                <div class="col-lg-7">
                    <div class="card shadow-sm">
                        <div class="card-header bg-primary text-white">Dados da eleição</div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('eleicoes.update', $eleicao) }}">
                                @csrf
                                @method('PUT')
                                @include('eleicoes._form')
                                <div class="text-end">
                                    <button type="submit" class="btn btn-primary">Salvar alterações</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-primary text-white">Candidatos</div>
                        <ul class="list-group list-group-flush">
                            @forelse ($eleicao->candidatos as $candidato)
                                <li class="list-group-item d-flex align-items-center gap-3">
                                    @include('eleicoes._foto', ['candidato' => $candidato, 'tamanho' => 48])
                                    <span class="flex-grow-1">{{ $candidato->nome }}</span>
                                    <form method="POST" action="{{ route('eleicoes.candidatos.destroy', [$eleicao, $candidato]) }}"
                                        onsubmit="return confirm(@js('Remover ' . $candidato->nome . '?'))">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger" title="Remover">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </li>
                            @empty
                                <li class="list-group-item text-muted">Nenhum candidato cadastrado.</li>
                            @endforelse
                        </ul>
                        <div class="card-body border-top">
                            <form method="POST" action="{{ route('eleicoes.candidatos.store', $eleicao) }}" enctype="multipart/form-data">
                                @csrf
                                <div class="mb-2">
                                    <input type="text" name="nome" class="form-control @error('nome') is-invalid @enderror"
                                        placeholder="Nome do candidato" value="{{ old('nome') }}" required maxlength="255">
                                    @error('nome') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                <div class="mb-2">
                                    <input type="file" name="foto" accept="image/jpeg,image/png,image/webp"
                                        class="form-control @error('foto') is-invalid @enderror">
                                    @error('foto') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    <div class="form-text">Foto opcional, até 2 MB.</div>
                                </div>
                                <button class="btn btn-outline-primary w-100"><i class="fa-solid fa-plus me-1"></i> Adicionar candidato</button>
                            </form>
                        </div>
                    </div>

                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-primary text-white">Eleitores</div>
                        <div class="card-body">
                            <p class="mb-2">
                                <strong>{{ $eleitoresPrevistos }}</strong> associado(s) com as situações marcadas.
                            </p>

                            @if ($semLogin->isNotEmpty())
                                <div class="alert alert-warning py-2 mb-2">
                                    <strong>{{ $semLogin->count() }}</strong> não têm login no sistema e não vão conseguir votar.
                                    <a class="alert-link" data-bs-toggle="collapse" href="#sem-login">Ver lista</a>
                                </div>
                                <div class="collapse" id="sem-login">
                                    <ul class="small mb-2" style="max-height: 200px; overflow-y: auto">
                                        @foreach ($semLogin as $associado)
                                            <li>{{ $associado->nome }} @if ($associado->matricula) ({{ $associado->matricula }}) @endif</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <p class="small text-muted mb-0">
                                A lista é congelada na abertura: quem mudar de situação depois não entra nem sai.
                            </p>
                        </div>
                    </div>

                    <div class="card shadow-sm border-success">
                        <div class="card-body">
                            <form method="POST" action="{{ route('eleicoes.abrir', $eleicao) }}"
                                onsubmit="return confirm('Abrir a eleição? A lista de eleitores será congelada e nada mais poderá ser alterado.')">
                                @csrf
                                <button class="btn btn-success w-100 mb-2">
                                    <i class="fa-solid fa-lock me-1"></i> Abrir eleição
                                </button>
                            </form>
                            <p class="small text-muted mb-3">
                                Depois de aberta, a eleição não pode ser editada. Os votos são aceitos apenas entre o início e o fim.
                            </p>
                            <form method="POST" action="{{ route('eleicoes.destroy', $eleicao) }}"
                                onsubmit="return confirm('Excluir este rascunho?')">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger">Excluir rascunho</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        {{-- ================= ABERTA: participação ================= --}}
        @if ($eleicao->status === \App\Models\Eleicao::ABERTA)
            @php $percentual = $totalEleitores ? round($totalVotantes * 100 / $totalEleitores, 1) : 0; @endphp
            <div class="row g-4">
                <div class="col-lg-7">
                    <div class="card shadow-sm">
                        <div class="card-header bg-primary text-white">Participação</div>
                        <div class="card-body">
                            <p class="fs-4 mb-2">
                                <strong>{{ $totalVotantes }}</strong> de {{ $totalEleitores }} eleitores votaram
                                <span class="text-muted">({{ number_format($percentual, 1, ',', '.') }}%)</span>
                            </p>
                            <div class="progress mb-3" style="height: 20px" role="progressbar"
                                aria-valuenow="{{ $percentual }}" aria-valuemin="0" aria-valuemax="100">
                                <div class="progress-bar bg-success" style="width: {{ $percentual }}%"></div>
                            </div>
                            <p class="text-muted mb-0">
                                <i class="fa-solid fa-user-secret me-1"></i>
                                Os votos por candidato só aparecem depois da apuração.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-primary text-white">Candidatos</div>
                        <ul class="list-group list-group-flush">
                            @foreach ($eleicao->candidatos as $candidato)
                                <li class="list-group-item d-flex align-items-center gap-3">
                                    @include('eleicoes._foto', ['candidato' => $candidato, 'tamanho' => 40])
                                    {{ $candidato->nome }}
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    @if ($eleicao->aguardandoApuracao())
                        <form method="POST" action="{{ route('eleicoes.apurar', $eleicao) }}"
                            onsubmit="return confirm('Apurar a eleição agora? O resultado será congelado.')">
                            @csrf
                            <button class="btn btn-primary btn-lg w-100">
                                <i class="fa-solid fa-square-poll-vertical me-1"></i> Apurar resultado
                            </button>
                        </form>
                    @else
                        <div class="alert alert-info mb-0">A apuração fica disponível depois de {{ $eleicao->fim->format('d/m/Y \à\s H:i') }}.</div>
                    @endif
                </div>
            </div>
        @endif

        {{-- ================= CANCELADA / ANULADA ================= --}}
        @if ($eleicao->cancelada())
            <div class="alert alert-danger">
                <h5 class="alert-heading">
                    <i class="fa-solid fa-ban me-1"></i>
                    Eleição {{ $eleicao->anulada() ? 'anulada' : 'cancelada' }} em {{ $eleicao->cancelada_em->format('d/m/Y \à\s H:i') }}
                    @if ($eleicao->canceladaPor) por {{ $eleicao->canceladaPor->name }} @endif
                </h5>
                <p class="mb-1" style="white-space: pre-line"><strong>Motivo:</strong> {{ $eleicao->motivo_cancelamento }}</p>
                @unless ($eleicao->anulada())
                    <p class="mb-0">
                        {{ $totalVotantes }} de {{ $totalEleitores }} eleitores tinham votado.
                        Os votos não foram contados e não serão mostrados.
                    </p>
                @endunless
            </div>

            @unless ($eleicao->anulada())
                <div class="text-end">
                    <a href="{{ route('eleicoes.ata', $eleicao) }}" target="_blank" class="btn btn-outline-primary">
                        <i class="fa-solid fa-file-lines me-1"></i> Ata de cancelamento
                    </a>
                </div>
            @endunless
        @endif

        {{-- ================= APURADA (ou anulada): resultado ================= --}}
        @if ($eleicao->temResultado())
            @include('eleicoes._resultado', ['eleicao' => $eleicao])

            <div class="card shadow-sm mt-4">
                <div class="card-body d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                    <div>
                        @if ($integra)
                            <span class="text-success"><i class="fa-solid fa-shield-halved me-1"></i> Conferência ok: a urna bate com o resultado apurado.</span>
                        @else
                            <span class="text-danger fw-bold"><i class="fa-solid fa-triangle-exclamation me-1"></i> Atenção: a urna não bate com o resultado apurado. Comunique a comissão eleitoral.</span>
                        @endif
                        <div class="small text-muted text-break">Código de verificação: <code>{{ $eleicao->hash_apuracao }}</code></div>
                    </div>
                    <a href="{{ route('eleicoes.ata', $eleicao) }}" target="_blank" class="btn btn-outline-primary">
                        <i class="fa-solid fa-file-lines me-1"></i> Ata da eleição
                    </a>
                </div>
            </div>
        @endif

        @if ($eleicao->podeCancelar())
            @include('eleicoes._cancelar')
        @endif

        {{-- ================= REGISTRO DE AÇÕES ================= --}}
        <div class="card shadow-sm mt-4">
            <div class="card-header">Registro de ações</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Usuário</th>
                            <th>Ação</th>
                            <th>Detalhes</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($eleicao->registros as $registro)
                            <tr>
                                <td class="text-nowrap">{{ $registro->created_at->format('d/m/Y H:i:s') }}</td>
                                <td>{{ $registro->usuario->name ?? '—' }}</td>
                                <td>{{ $registro->acaoDescricao() }}</td>
                                <td class="text-break">{{ $registro->detalhes }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
