@extends('layouts.main')

@section('title', 'ASPRA-RN - Reunião por vídeo')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    @php $R = \App\Models\Reuniao\Reuniao::class; $P = \App\Models\Reuniao\Participante::class; @endphp
    <div class="container py-4">
        <a href="{{ route('reunioes.index') }}" class="small">&larr; Reuniões por vídeo</a>
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mt-1 mb-3">
            <div>
                <h3 class="mb-0">{{ $reuniao->titulo }}</h3>
                <div class="text-muted small">
                    {{ $R::TIPOS[$reuniao->tipo] }}
                    @if ($reuniao->caso) · Caso <a href="{{ route('juridico.casos.show', $reuniao->caso) }}">{{ $reuniao->caso->numero }}</a> (sigiloso como o caso) @endif
                    @if ($reuniao->unidade) · {{ $reuniao->unidade->rotulo() }} @endif
                    @if ($reuniao->regional) · {{ $reuniao->regional->nome }} @endif
                    · {{ $reuniao->inicio_previsto?->format('d/m/Y \à\s H:i') ?? 'sem data' }}
                    · {{ $reuniao->modo === 'ampla' ? 'ampla (até ' . $R::LIMITE_AMPLA . ')' : 'até ' . $R::LIMITE_SISTEMA . ' pessoas, dentro do sistema' }}
                    · marcada por {{ $reuniao->criador?->name }}
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <span class="badge fs-6 text-bg-{{ $R::STATUS[$reuniao->status][1] }}">{{ $R::STATUS[$reuniao->status][0] }}</span>
                @unless ($reuniao->encerrada())
                    <a href="{{ route('reuniao.sala', $reuniao->codigo) }}" class="btn btn-success"><i class="bi bi-camera-video"></i> Entrar na sala</a>
                    @if ($gestor)<form method="POST" action="{{ route('reunioes.encerrar', $reuniao) }}" onsubmit="return confirm('Encerrar a reunião? Quem estiver na sala sai, as votações abertas são encerradas e os códigos de presença são gerados.')">@csrf<button class="btn btn-outline-danger">Encerrar reunião</button></form>@endif
                @else
                    @if ($gestor && !$reuniao->privada())<a href="{{ route('reunioes.relatorio', $reuniao) }}" target="_blank" class="btn btn-primary"><i class="bi bi-file-earmark-text"></i> Relatório (presença, votações e ata)</a>@endif
                    @if ($gestor && $reuniao->gravacao !== 'gravando')@include('video._gravacoes', ['rota' => 'reunioes.gravacao', 'de' => $reuniao, 'texto' => 'Gravação', 'classe' => 'btn btn-outline-secondary'])@endif
                @endunless
            </div>
        </div>
        @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
        @if ($reuniao->pauta)<div class="alert alert-light border small"><b>Pauta:</b> {!! nl2br(e($reuniao->pauta)) !!}</div>@endif
        @if ($reuniao->modo === 'ampla' && $reuniao->linkVideochamada())
            <div class="alert alert-info small"><i class="bi bi-link-45deg"></i> Videochamada da reunião ampla: <a href="{{ $reuniao->linkVideochamada() }}" target="_blank" rel="noopener">{{ $reuniao->linkVideochamada() }}</a>. Os participantes entram pela sala do sistema (presença, votação) e de lá abrem a videochamada.</div>
        @endif

        <div class="row g-3">
            <div class="col-lg-7">
                <div class="card shadow-sm mb-3">
                    <div class="card-header"><b><i class="bi bi-people"></i> Participantes</b> <span class="small text-muted">({{ $reuniao->participantes->whereNotIn('status', ['removido', 'recusado'])->count() }})</span></div>
                    <div class="table-responsive"><table class="table table-sm mb-0 align-middle">
                        <thead class="table-light"><tr><th>Nome</th><th>Vínculo</th><th>CPF</th><th>Situação</th><th>Tempo</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($reuniao->participantes->sortBy(fn ($p) => [$p->papel !== 'organizador', $p->id]) as $p)
                            <tr @class(['text-muted' => in_array($p->status, ['removido', 'recusado'])])>
                                <td>{{ $p->nomeExibido() }}@if ($p->parentesco) ({{ $p->parentesco }})@endif @if ($p->papel === 'organizador')<span class="badge text-bg-primary">organiza</span>@endif
                                    @if ($p->externo && $p->nome_informado && $p->nome_informado !== $p->nome)<div class="small text-muted">convite em nome de {{ $p->nome }}</div>@endif</td>
                                <td class="small">{{ $p->vinculo() }}</td>
                                <td class="small font-monospace">{{ $p->cpfMascarado() ?? '—' }}</td>
                                <td><span class="badge text-bg-{{ $p->dentro() ? 'success' : $P::STATUS[$p->status][1] }}">{{ $p->dentro() ? 'Na sala agora' : $P::STATUS[$p->status][0] }}</span></td>
                                <td class="small">{{ $p->segundos ? $p->minutos() . ' min' : '' }}</td>
                                <td class="text-end">
                                    @if ($gestor && !$reuniao->encerrada() && $p->papel !== 'organizador' && !in_array($p->status, ['removido']))
                                        <form method="POST" action="{{ route('reunioes.retirar', [$reuniao, $p]) }}" onsubmit="return confirm('Retirar {{ addslashes($p->nomeExibido()) }} da reunião?')">@csrf<button class="btn btn-sm btn-link text-danger p-0">retirar</button></form>
                                    @endif
                                </td>
                            </tr>
                            @if ($gestor && $p->externo && !$reuniao->encerrada() && in_array($p->status, ['convidado', 'espera']))
                                <tr class="{{ session('convite_novo') == $p->id ? 'table-warning' : '' }}"><td colspan="6" class="small">
                                    Código de <b>{{ $p->nome }}</b>: <span class="font-monospace fw-bold">{{ $p->codigo_convite }}</span>
                                    @if ($p->cpf_previo)· só entra com o CPF {{ $p->cpfMascarado() }}@endif
                                    @php $texto = $servico->textoConvite($reuniao, $p); @endphp
                                    <textarea class="d-none" id="convite-{{ $p->id }}">{{ $texto }}</textarea>
                                    <button type="button" class="btn btn-sm btn-outline-secondary py-0 ms-2" onclick="navigator.clipboard.writeText(document.getElementById('convite-{{ $p->id }}').value); this.textContent='Copiado!'"><i class="bi bi-clipboard"></i> Copiar convite</button>
                                    <a class="btn btn-sm btn-outline-success py-0" target="_blank" rel="noopener" href="https://wa.me/{{ $p->telefone ? '55' . ltrim($p->telefone, '0') : '' }}?text={{ rawurlencode($texto) }}"><i class="bi bi-whatsapp"></i> WhatsApp</a>
                                </td></tr>
                            @endif
                        @endforeach
                        </tbody>
                    </table></div>
                </div>

                @if ($reuniao->privada())
                    <div class="alert alert-info small"><i class="bi bi-shield-lock"></i> Atendimento privado: só você e o atendido veem. A ASPRA sabe apenas quantos atendimentos houve no mês, sem nomes. Sem ata, relatório nem gravação.</div>
                @endif
                @if ($gestor && !$reuniao->encerrada() && !$reuniao->privada())
                    <div class="card shadow-sm mb-3">
                        <div class="card-header"><b><i class="bi bi-person-plus"></i> Convidar quem tem acesso ao sistema</b> <span class="small text-muted">(equipe ou associado: entra direto, sem sala de espera)</span></div>
                        <form method="POST" action="{{ route('reunioes.convidar', $reuniao) }}" class="card-body">@csrf
                            @if ($sugestoes->isNotEmpty())
                                <div class="small fw-semibold mb-1">{{ $reuniao->caso ? 'Responsáveis e associados do caso' : ($reuniao->unidade ? 'Membros do setor' : 'Sugestões') }}:</div>
                                <div class="row row-cols-1 row-cols-md-2 small mb-2">
                                    @foreach ($sugestoes->take(60) as $s)<label class="col"><input type="checkbox" name="usuarios[]" value="{{ $s->id }}"> {{ $s->name }}</label>@endforeach
                                </div>
                            @endif
                            <div class="input-group input-group-sm">
                                <input name="busca" class="form-control" placeholder="Ou digite o e-mail ou o CPF da pessoa" maxlength="150">
                                <button class="btn btn-primary">Convidar</button>
                            </div>
                            <div class="form-text">O convidado recebe o aviso na Minha Página (associado) e vê a reunião na lista de Reuniões por vídeo.</div>
                        </form>
                    </div>
                    <div class="card shadow-sm mb-3">
                        <div class="card-header"><b><i class="bi bi-person-badge"></i> Convidado de fora</b> <span class="small text-muted">(testemunha, parte, empresa, pessoa de outra cidade ou estado)</span></div>
                        <form method="POST" action="{{ route('reunioes.convidar-externo', $reuniao) }}" class="card-body row g-2">@csrf
                            <div class="col-md-5"><input name="nome" class="form-control form-control-sm" required maxlength="200" placeholder="Nome completo"></div>
                            <div class="col-md-3"><input name="cpf" class="form-control form-control-sm" maxlength="20" placeholder="CPF (se souber)"></div>
                            <div class="col-md-2"><input name="telefone" class="form-control form-control-sm" maxlength="20" placeholder="WhatsApp (DDD)"></div>
                            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Gerar convite</button></div>
                            <div class="col-12 form-text">Cada convidado recebe um <b>código só dele</b>. Na entrada, ele digita nome, CPF e o código, e fica na sala de espera até você aceitar.
                                Se você informar o CPF aqui, só entra quem digitar esse mesmo CPF.</div>
                        </form>
                    </div>
                @endif
            </div>

            <div class="col-lg-5">
                @unless ($reuniao->privada())
                <div class="card shadow-sm mb-3">
                    <div class="card-header"><b><i class="bi bi-check2-square"></i> Votações</b></div>
                    <div class="card-body small">
                        @forelse ($reuniao->votacoes as $v)
                            <div class="border rounded p-2 mb-2">
                                <b>{{ $v->pergunta }}</b> <span class="badge text-bg-{{ $v->status === 'aberta' ? 'danger' : 'secondary' }}">{{ $v->status === 'aberta' ? 'aberta' : 'encerrada' }}</span> <span class="text-muted">{{ $v->modo === 'secreto' ? 'secreta' : 'nominal' }} · {{ $v->votos_count }} voto(s)</span>
                                @if ($v->status === 'encerrada')<div>@foreach ($v->resultado() as $o => $n)<span class="me-3">{{ $o }}: <b>{{ $n }}</b></span>@endforeach</div>@endif
                            </div>
                        @empty
                            <div class="text-muted">Nenhuma votação. As votações são abertas pela tela da reunião, durante a reunião.</div>
                        @endforelse
                    </div>
                </div>
                @if ($gestor)
                    <form method="POST" action="{{ route('reunioes.ata', $reuniao) }}" class="card shadow-sm mb-3">@csrf
                        <div class="card-header"><b><i class="bi bi-journal-text"></i> Ata / resumo da reunião</b></div>
                        <div class="card-body"><textarea name="ata" class="form-control form-control-sm" rows="10" maxlength="60000" placeholder="O que foi tratado e decidido…">{{ $reuniao->ata }}</textarea></div>
                        <div class="card-footer text-end"><button class="btn btn-sm btn-primary">Salvar ata</button></div>
                    </form>
                @endif
                @endunless
                @if ($reuniao->gravacao_permitida)<div class="small text-muted"><i class="bi bi-record-circle"></i> Gravação permitida: só grava se todos os presentes concordarem na hora. Situação: {{ ['nao' => 'não gravada', 'pedida' => 'pedido em andamento', 'gravando' => 'gravando', 'gravada' => 'gravada', 'recusada' => 'alguém não concordou'][$reuniao->gravacao] ?? $reuniao->gravacao }}.</div>@endif
            </div>
        </div>
    </div>
@endsection
