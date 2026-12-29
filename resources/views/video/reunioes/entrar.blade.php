@extends('layouts.main')

@section('title', 'ASPRA-RN - Entrar na reunião por vídeo')

@section('content')
    @auth @include('dashboard.layouts.nav-dashboard') @endauth
    <div class="container py-4" style="max-width: 620px">
        <div class="card shadow-sm">
            <div class="card-header text-white" style="background:#0a499c">
                <h5 class="mb-0"><i class="bi bi-camera-video"></i> {{ $reuniao->privada() ? 'Atendimento por vídeo' : 'Reunião por vídeo' }} – ASPRA PM/RN</h5>
                <div class="small">{{ $reuniao->privada() ? (($reuniao->empresa?->nome ?? 'Profissional conveniado') . ($reuniao->empresa?->registroProfissional() ? ' – ' . $reuniao->empresa->registroProfissional() : '')) : ($reuniao->sigilosa() ? 'Reunião do setor Jurídico' : $reuniao->titulo) }}{{ $reuniao->inicio_previsto ? ' · ' . $reuniao->inicio_previsto->format('d/m/Y \à\s H:i') : '' }}</div>
            </div>
            <form method="POST" action="{{ route('reuniao.entrar', $reuniao->codigo) }}" class="card-body">@csrf
                @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
                @if ($p && in_array($p->status, ['removido', 'recusado']))
                    <div class="alert alert-secondary">Sua entrada nesta reunião não foi autorizada por quem organiza. Se acha que é engano, fale com quem convidou você.</div>
                @endif

                @if ($logadoConvidado)
                    <p>Olá, <b>{{ $p->nome }}</b>. Você foi convidado(a) para esta reunião.</p>
                @else
                    <p class="small text-muted">Para entrar, informe seus dados e o código que você recebeu no convite. Cada código é individual.</p>
                    <div class="mb-2"><label class="form-label small fw-semibold">Nome completo</label><input name="nome" class="form-control" required maxlength="200" value="{{ old('nome') }}" autocomplete="name"></div>
                    <div class="row g-2 mb-2">
                        <div class="col-7"><label class="form-label small fw-semibold">CPF</label><input name="cpf" class="form-control" required maxlength="14" inputmode="numeric" placeholder="000.000.000-00" autocomplete="off"></div>
                        <div class="col-5"><label class="form-label small fw-semibold">Código do convite</label><input name="codigo" class="form-control text-uppercase font-monospace" required maxlength="12" value="{{ old('codigo') }}" placeholder="ABCD-2345"></div>
                    </div>
                @endif

                @if ($reuniao->privada())
                <div class="alert alert-info small mt-3">
                    <b><i class="bi bi-shield-lock"></i> Atendimento privado:</b> só você e o profissional participam. A ASPRA não tem acesso ao conteúdo do atendimento e nada é gravado.
                    O sistema registra apenas que o atendimento aconteceu, para o controle do convênio, sem mostrar nomes à ASPRA.
                    @unless ($logadoConvidado) O nome, o CPF e o código servem para o profissional confirmar que é você. Depois de entrar, aguarde na <b>sala de espera</b> até o profissional aceitar. @endunless
                </div>
                <label class="d-flex gap-2 mb-2"><input type="checkbox" name="ciente" value="1" required class="form-check-input mt-1"> <span>Estou ciente e quero entrar no atendimento.</span></label>
                @else
                <div class="alert alert-warning small mt-3">
                    <b><i class="bi bi-info-circle"></i> Antes de entrar:</b> o sistema da ASPRA registra automaticamente a sua presença nesta reunião
                    (nome{{ $logadoConvidado ? '' : ', CPF' }}, horário de entrada e saída e tempo de participação). Esses dados servem só para identificar os participantes
                    e compor o relatório da reunião, que tem código de conferência.
                    @unless ($logadoConvidado) Depois de entrar, você aguarda na <b>sala de espera</b> até quem organiza aceitar a sua entrada. @endunless
                </div>
                <label class="d-flex gap-2 mb-2"><input type="checkbox" name="ciente" value="1" required class="form-check-input mt-1"> <span>Estou ciente de que a minha presença será registrada.</span></label>
                @endif

                @if ($reuniao->gravacao === 'gravando')
                    <div class="alert alert-danger small mb-2"><i class="bi bi-record-circle"></i> <b>Esta reunião está sendo gravada</b> com a concordância de todos os presentes. Para entrar agora, é preciso concordar com a gravação.</div>
                    <label class="d-flex gap-2 mb-2"><input type="checkbox" name="gravacao" value="sim" required class="form-check-input mt-1"> <span>Concordo com a gravação da reunião.</span></label>
                @endif

                <p class="small text-muted mb-3">Funciona no celular ou no computador. O navegador vai pedir permissão para usar a câmera e o microfone.</p>
                <button class="btn btn-primary w-100 btn-lg"><i class="bi bi-box-arrow-in-right"></i> Entrar na reunião</button>
            </form>
        </div>
        <p class="text-center small text-muted mt-3">Você está usando o sistema da ASPRA PM/RN. {{ $reuniao->privada() ? "O atendimento é conduzido pelo profissional conveniado" : "A reunião é conduzida por pessoas da associação" }}; o sistema só faz a conexão{{ $reuniao->privada() ? "" : " e o registro" }}.</p>
    </div>
@endsection
