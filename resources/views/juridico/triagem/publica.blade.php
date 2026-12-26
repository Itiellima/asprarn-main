<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex, nofollow">
    <title>Atendimento jurídico – ASPRA PM/RN</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>body{background:#f5f6f8} .topo{background:#0a499c;color:#fff} .topo b{color:#fff}</style>
</head>
<body>
<div class="topo py-3 mb-3"><div class="container d-flex align-items-center gap-3" style="max-width:720px">
    <img src="/img/ASPRA-branco.png" alt="ASPRA PM/RN" style="height:48px">
    <div><b>Jurídico da ASPRA PM/RN</b><div class="small">Atendimento ao associado</div></div>
</div></div>
<div class="container pb-5" style="max-width:720px">
    @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    @if (!$t || $t->status === 'cancelada' || (!$t->valida() && $t->status !== 'respondida'))
        <div class="card"><div class="card-body">
            <h5>Este link não está mais valendo</h5>
            <p class="mb-0">Ele pode ter vencido ou ter sido substituído por outro. Fale com o jurídico da ASPRA para receber um novo link.</p>
        </div></div>
    @elseif ($t->status === 'respondida')
        <div class="card"><div class="card-body">
            <h5>Recebemos suas informações</h5>
            <p class="mb-0">Obrigado, {{ explode(' ', $t->associado->nome)[0] }}. O jurídico da ASPRA vai analisar e entrar em contato. Não precisa enviar de novo.</p>
        </div></div>
    @elseif (!$confirmado)
        <div class="card"><div class="card-body">
            <p class="small text-muted mb-2">Atendimento automático do Jurídico da ASPRA PM/RN (sistema, não é uma pessoa).</p>
            <h5>Confirme quem é você</h5>
            <p>Para proteger seus dados, digite o seu CPF.</p>
            <form method="POST" action="{{ route('juridico.triagem.confirmar', $token) }}" class="d-flex gap-2">@csrf
                <input name="cpf" class="form-control" inputmode="numeric" placeholder="000.000.000-00" required autocomplete="off">
                <button class="btn btn-primary">Continuar</button>
            </form>
        </div></div>
    @else
        <form method="POST" action="{{ route('juridico.triagem.responder', $token) }}" enctype="multipart/form-data">@csrf
            <div class="card mb-3"><div class="card-body">
                <h5 class="mb-1">Olá, {{ explode(' ', $t->associado->nome)[0] }}</h5>
                <p class="mb-2"><strong>Você está sendo atendido por um sistema automático do Jurídico da ASPRA PM/RN, não por uma pessoa.</strong>
                    Suas respostas e documentos vão para os advogados da ASPRA, que vão analisar e entrar em contato.</p>
                <p class="text-muted small mb-0">Assunto: {{ $t->caso->tipo->nome }}. Responda com calma; você pode enviar fotos dos documentos pelo celular. Este link vale até {{ $t->expira_em->format('d/m/Y') }}.</p>
            </div></div>

            @if ($t->perguntas)
                <div class="card mb-3"><div class="card-header fw-semibold">Perguntas</div><div class="card-body">
                    @foreach ($t->perguntas as $i => $p)
                        <div class="mb-3">
                            <label class="form-label">{{ $p['texto'] }} @if ($p['obrigatoria'] ?? false)<span class="text-danger">*</span>@endif</label>
                            @switch($p['tipo'] ?? 'texto')
                                @case('sim_nao')
                                    <div>@foreach (['Sim', 'Não'] as $op)<div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="respostas[{{ $i }}]" value="{{ $op }}" id="r{{ $i }}{{ $op }}" @checked(old("respostas.$i") === $op)><label class="form-check-label" for="r{{ $i }}{{ $op }}">{{ $op }}</label></div>@endforeach</div>
                                    @break
                                @case('data')
                                    <input type="date" name="respostas[{{ $i }}]" value="{{ old("respostas.$i") }}" class="form-control" style="max-width:14rem">
                                    @break
                                @case('opcoes')
                                    <select name="respostas[{{ $i }}]" class="form-select"><option value="">Escolha…</option>@foreach ($p['opcoes'] ?? [] as $op)<option @selected(old("respostas.$i") === $op)>{{ $op }}</option>@endforeach</select>
                                    @break
                                @default
                                    <textarea name="respostas[{{ $i }}]" rows="2" class="form-control">{{ old("respostas.$i") }}</textarea>
                            @endswitch
                        </div>
                    @endforeach
                </div></div>
            @endif

            <div class="card mb-3"><div class="card-header fw-semibold">Conte o que aconteceu</div><div class="card-body">
                <textarea name="depoimento" rows="6" class="form-control" placeholder="Explique com suas palavras: o que houve, quando, quem está envolvido e o que você espera da ASPRA.">{{ old('depoimento') }}</textarea>
            </div></div>

            <div class="card mb-3"><div class="card-header fw-semibold">Documentos</div><div class="card-body">
                @foreach ($t->caso->tipo->documentos_exigidos ?? [] as $i => $doc)
                    <div class="mb-2"><label class="form-label small mb-0">{{ $doc }}</label><input type="file" name="docs[{{ $i }}]" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.odt"></div>
                @endforeach
                <div class="mt-3"><label class="form-label small mb-0">Outros documentos, fotos ou áudios (opcional)</label><input type="file" name="extras[]" multiple class="form-control"></div>
                <div class="form-text">PDF, foto, Word ou áudio, até {{ config('juridico.max_upload_mb') }} MB cada.</div>
            </div></div>

            <div class="form-check mb-3"><input type="checkbox" name="aceite" value="1" class="form-check-input" id="ac" required>
                <label class="form-check-label" for="ac">Declaro que as informações são verdadeiras e autorizo o jurídico da ASPRA PM/RN a usá-las no meu atendimento.</label></div>
            <button class="btn btn-primary btn-lg w-100">Enviar para o jurídico</button>
        </form>
    @endif
</div>
</body>
</html>
