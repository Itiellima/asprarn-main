@extends('layouts.main')
@section('title', $p->titulo . ' – Votação ASPRA')
@php
    $sit = $p->situacao(); $editavel = $p->editavel(); $porPergunta = $p->porPergunta();
    $passos = ['preparacao' => 'Preparação', 'aguardando' => 'Zerésima', 'aberta' => 'Votação', 'encerrada' => 'Encerramento', 'apurada' => 'Apuração'];
    $ordem = array_keys($passos); $pos = array_search($sit, $ordem);
@endphp
@section('content')
@include('votacao.gestao._nav')
<div class="container">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
        <div><div class="small text-muted"><a href="{{ route('votacao.gestao.index') }}">Votações</a> / {{ $p->tipoDescricao() }}</div>
            <h4 class="mb-0">{{ $p->titulo }}</h4>
            <div class="small text-muted">De {{ $p->inicio->format('d/m/Y H:i') }} a {{ $p->fim->format('d/m/Y H:i') }}{{ $p->diretoria ? ' · ' . $p->diretoria->nome : '' }}{{ $p->voto_aberto ? ' · voto aberto' : ' · voto secreto' }}
                @if ($p->exige_quite && $p->quite_referencia) · quite: {{ $p->quite_meses }} {{ $p->quite_meses > 1 ? 'meses' : 'mês' }} até {{ $p->quite_referencia->format('m/Y') }}@endif</div></div>
        <span class="badge text-bg-{{ $p->situacaoCor() }} fs-6">{{ $p->situacaoDescricao() }}</span>
    </div>
    @if ($sit !== 'cancelada')
        <div class="d-flex flex-wrap gap-1 mb-3">
            @foreach ($passos as $k => $nome)@php $i = array_search($k, $ordem); @endphp
                <span class="badge rounded-pill px-3 py-2 {{ $i < $pos ? 'text-bg-light border' : ($i === $pos ? 'text-bg-primary' : 'bg-white text-muted border') }}"><i class="bi {{ $i < $pos ? 'bi-check2' : 'bi-circle' }}"></i> {{ $nome }}</span>
                @if (!$loop->last)<i class="bi bi-chevron-right text-muted align-self-center"></i>@endif
            @endforeach
        </div>
    @else
        <div class="alert alert-danger">Cancelada em {{ $p->cancelado_em->format('d/m/Y H:i') }}. Motivo: {{ $p->cancelado_motivo }}</div>
    @endif

    <div class="row g-3">
        <div class="col-lg-8">
            @if ($p->descricao)<div class="card mb-3"><div class="card-body small" style="white-space:pre-line">{{ $p->descricao }}</div></div>@endif

            @foreach ($p->cedulas as $c)
                @php $est = $porCedula[$c->id] ?? null; @endphp
                <div class="card mb-3">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span class="fw-semibold">{{ $porPergunta ? 'Pergunta: ' : 'Cédula: ' }}{{ $c->titulo }}{{ $c->regional ? ' · Regional ' . $c->regional->nome : '' }}</span>
                        <span class="small text-muted">{{ $est->aptos ?? 0 }} eleitores{{ $sit !== 'preparacao' ? ' · ' . ($est->votaram ?? 0) . ' votaram' : '' }}</span>
                    </div>
                    <ul class="list-group list-group-flush">
                        @foreach ($c->opcoes as $o)
                            <li class="list-group-item d-flex gap-3 align-items-center">
                                @if ($o->foto)<img src="{{ route('votacao.gestao.opcoes.foto', $o) }}" alt="Foto" style="width:56px;height:56px;object-fit:cover" class="border">@elseif (!$porPergunta)<div class="border d-flex align-items-center justify-content-center fw-bold" style="width:56px;height:56px">{{ $o->numero ?: '—' }}</div>@endif
                                <div class="flex-grow-1">
                                    <div class="fw-semibold">{{ $o->numero ? $o->numero . ' – ' : '' }}{{ $o->nome }}</div>
                                    @if ($o->associado)<div class="small text-muted">Candidato/cabeça de chapa: {{ $o->associado->nome }} · filiado em {{ $o->associado->dt_inclusao?->format('d/m/Y') ?? 'sem data (o desempate do Estatuto precisa dela)' }}</div>@endif
                                    @if ($o->detalhes)<div class="small" style="white-space:pre-line">{{ $o->detalhes }}</div>@endif
                                </div>
                                @if ($editavel && !$porPergunta)
                                    <form method="POST" action="{{ route('votacao.gestao.opcoes.destroy', $o) }}" onsubmit="return confirm('Excluir {{ $o->nome }}?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" title="Excluir"><i class="bi bi-trash"></i></button></form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($editavel)
                        <div class="card-footer">
                            @unless ($porPergunta)
                                <details class="acao"><summary><i class="bi bi-plus-lg"></i> Incluir chapa ou candidato</summary>
                                    <form method="POST" action="{{ route('votacao.gestao.opcoes.store', $c) }}" enctype="multipart/form-data" class="row g-2">@csrf
                                        <div class="col-md-2"><input name="numero" class="form-control form-control-sm" placeholder="Nº" maxlength="10"></div>
                                        <div class="col-md-6"><input name="nome" class="form-control form-control-sm" placeholder="Nome da chapa ou do candidato" required maxlength="200"></div>
                                        <div class="col-md-4"><input name="cpf" class="form-control form-control-sm" placeholder="CPF do candidato/cabeça de chapa"></div>
                                        <div class="col-md-8"><textarea name="detalhes" rows="2" class="form-control form-control-sm" placeholder="Membros da chapa e cargos (um por linha)"></textarea></div>
                                        <div class="col-md-4"><input type="file" name="foto" accept="image/jpeg,image/png" class="form-control form-control-sm"><div class="form-text">Foto (opcional, até 4 MB)</div></div>
                                        <div class="col-12"><button class="btn btn-sm btn-primary">Incluir</button> <span class="small text-muted">O CPF do candidato ou cabeça de chapa serve para o desempate do Estatuto (mais antigo como associado; depois, o mais idoso).</span></div>
                                    </form>
                                </details>
                            @endunless
                            <details class="acao"><summary><i class="bi bi-pencil"></i> {{ $porPergunta ? 'Alterar o texto da pergunta' : 'Alterar a cédula' }}</summary>
                                <form method="POST" action="{{ route('votacao.gestao.cedulas.update', [$p, $c]) }}" class="row g-2">@csrf @method('PUT')
                                    <div class="col-md-{{ $p->tipo === 'regional' ? 6 : 10 }}"><input name="titulo" value="{{ $c->titulo }}" class="form-control form-control-sm" required maxlength="250"></div>
                                    @if ($p->tipo === 'regional')<div class="col-md-4"><select name="regional_id" class="form-select form-select-sm" required>@foreach ($regionais as $r)<option value="{{ $r->id }}" @selected($c->regional_id === $r->id)>{{ $r->nome }}</option>@endforeach</select></div>@endif
                                    <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Salvar</button></div>
                                </form>
                                @if ($p->tipo === 'regional')<form method="POST" action="{{ route('votacao.gestao.cedulas.destroy', $c) }}" class="mt-1" onsubmit="return confirm('Excluir a cédula desta regional?')">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger p-0">Excluir esta cédula</button></form>@endif
                            </details>
                        </div>
                    @endif
                </div>
            @endforeach

            @if ($editavel && $p->tipo === 'regional')
                <div class="card mb-3"><div class="card-body">
                    <form method="POST" action="{{ route('votacao.gestao.cedulas.store', $p) }}" class="row g-2">@csrf
                        <div class="col-md-5"><select name="regional_id" class="form-select" required><option value="">Regional…</option>@foreach ($regionais as $r)<option value="{{ $r->id }}">{{ $r->nome }}</option>@endforeach</select></div>
                        <div class="col-md-5"><input name="titulo" class="form-control" placeholder="Título da cédula" value="Representante da Regional" required maxlength="250"></div>
                        <div class="col-md-2"><button class="btn btn-primary w-100">Incluir</button></div>
                    </form>
                    <div class="form-text">Uma cédula para cada regional que terá eleição. O associado vota na cédula da regional do seu cadastro.</div>
                </div></div>
            @endif

            @if ($manuais->isNotEmpty() || $editavel)
                <div class="card mb-3"><div class="card-header fw-semibold">Incluídos pela Comissão ({{ $manuais->count() }})</div>
                    <ul class="list-group list-group-flush">
                        @forelse ($manuais as $m)
                            <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                                <div><div>{{ $m->associado?->nome }}</div><div class="small text-muted">Motivo: {{ $m->incluido_motivo }}</div></div>
                                @if ($editavel)<form method="POST" action="{{ route('votacao.gestao.eleitores.retirar', [$p, $m]) }}" onsubmit="return confirm('Retirar da folha de votação?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" title="Retirar"><i class="bi bi-x-lg"></i></button></form>@endif
                            </li>
                        @empty
                            <li class="list-group-item small text-muted">Ninguém incluído fora da regra.</li>
                        @endforelse
                    </ul>
                    @if ($editavel)
                        <div class="card-footer"><form method="POST" action="{{ route('votacao.gestao.eleitores.incluir', $p) }}" class="row g-2">@csrf
                            <div class="col-md-4"><input name="cpf" value="{{ old('cpf') }}" class="form-control form-control-sm" placeholder="CPF do associado" required></div>
                            <div class="col-md-6"><input name="motivo" value="{{ old('motivo') }}" class="form-control form-control-sm" placeholder="Motivo (ex.: filiado em 10/2026, sem 3 meses de folha)" required minlength="5" maxlength="500"></div>
                            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Incluir</button></div>
                        </form><div class="form-text">Para exceções à regra (efetivo, quite). Fica na auditoria e continua na folha quando ela for montada de novo.</div></div>
                    @endif
                </div>
            @endif
        </div>

        <div class="col-lg-4">
            <div class="card mb-3"><div class="card-header fw-semibold">Folha de votação</div><div class="card-body">
                <div class="d-flex justify-content-between"><span>Eleitores aptos</span><strong>{{ $aptos }}</strong></div>
                <div class="d-flex justify-content-between"><span>Com código de acesso</span><strong>{{ $comCodigo }}</strong></div>
                <div class="d-flex justify-content-between"><span>Já votaram</span><strong>{{ $votaram }}</strong></div>
                @if ($aptos && $sit !== 'preparacao')<div class="progress mt-2" style="height:8px"><div class="progress-bar" style="width:{{ round($votaram / $aptos * 100) }}%"></div></div>
                    <div class="small text-muted mt-1">Comparecimento de {{ round($votaram / $aptos * 100) }}%. Os votos só são contados na apuração.</div>@endif
                @if ($editavel)
                    <form method="POST" action="{{ route('votacao.gestao.colegio', $p) }}" class="mt-3">@csrf<button class="btn btn-sm btn-outline-primary w-100" onclick="return {{ $aptos ? "confirm('Montar de novo a folha? A atual (e os códigos já gerados) será substituída; as inclusões da Comissão ficam.')" : 'true' }}">{{ $aptos ? 'Montar de novo' : 'Montar a folha de votação' }}</button></form>
                    <div class="form-text">{{ $p->tipo === 'deliberacao' ? 'Membros ativos da diretoria/conselho.' : 'Associados efetivos, não desfiliados' . ($p->exige_quite ? ' e quites' : '') . '.' }}</div>
                @endif
                @if ($aptos && in_array($sit, ['preparacao', 'aguardando', 'aberta']))
                    <hr>
                    <div class="small mb-2">O associado vota pela <strong>área do associado</strong>, com a senha de sempre. Código de acesso só para quem não consegue entrar.</div>
                    <details class="small"><summary>Gerar código de acesso</summary>
                        <form method="POST" action="{{ route('votacao.gestao.codigos', $p) }}" target="_blank" class="mt-1">@csrf
                            <textarea name="cpfs" rows="2" class="form-control form-control-sm mb-1" placeholder="CPF(s), um por linha" required></textarea><button class="btn btn-sm btn-outline-dark"><i class="bi bi-key"></i> Gerar</button></form>
                        <form method="POST" action="{{ route('votacao.gestao.codigos', $p) }}" target="_blank" class="mt-2" onsubmit="return confirm('Gerar código para todos os eleitores que ainda não têm?')">@csrf
                            <button class="btn btn-sm btn-link p-0">Gerar para todos que ainda não têm</button></form>
                    </details>
                    <div class="form-text">O código aparece só uma vez; gerar de novo cancela o anterior.</div>
                @endif
            </div></div>

            <div class="card mb-3"><div class="card-header fw-semibold">Fases</div><div class="card-body d-grid gap-2">
                @if ($editavel)
                    <a href="{{ route('votacao.gestao.edit', $p) }}" class="btn btn-sm btn-outline-secondary">Editar dados da votação</a>
                    <form method="POST" action="{{ route('votacao.gestao.zeresima', $p) }}" onsubmit="return confirm('Emitir a zerésima? Depois dela, nada mais pode ser alterado nesta votação.')">@csrf<button class="btn btn-primary w-100">Emitir zerésima</button></form>
                    <div class="form-text">Confere se tudo está pronto, registra que não há votos e trava a votação. A abertura acontece sozinha no horário.</div>
                @endif
                @if ($p->zeresima_em)<a target="_blank" href="{{ route('votacao.gestao.relatorio-zeresima', $p) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-printer"></i> Zerésima</a>@endif
                @if (!$p->encerrado_em && ($sit === 'encerrada' || ($sit === 'aberta' && $aptos && $votaram >= $aptos)))
                    <form method="POST" action="{{ route('votacao.gestao.encerrar', $p) }}" onsubmit="return confirm('Encerrar a votação?')">@csrf<button class="btn btn-sm btn-warning w-100">Encerrar votação</button></form>
                @elseif ($sit === 'aberta')
                    <div class="small text-muted">A votação encerra sozinha em {{ $p->fim->format('d/m/Y \à\s H:i') }} (ou antes, se todos votarem). A apuração fica liberada depois disso.</div>
                @endif
                @if ($sit === 'encerrada')
                    <form method="POST" action="{{ route('votacao.gestao.apurar', $p) }}" onsubmit="return confirm('Fazer a apuração agora?')">@csrf<button class="btn btn-success w-100">Apurar</button></form>
                @endif
                @if ($p->apurado_em)
                    <a target="_blank" href="{{ route('votacao.gestao.resultado', $p) }}" class="btn btn-primary"><i class="bi bi-printer"></i> Resultado final</a>
                    <a target="_blank" href="{{ route('votacao.gestao.votantes', $p) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-printer"></i> Lista de eleitores</a>
                @endif
                @if (!$p->apurado_em && !$p->cancelado_em)
                    <details class="small mt-2"><summary class="text-danger">Cancelar votação</summary>
                        <form method="POST" action="{{ route('votacao.gestao.cancelar', $p) }}" class="mt-1">@csrf<input name="motivo" class="form-control form-control-sm mb-1" placeholder="Motivo" required minlength="5"><button class="btn btn-sm btn-danger">Cancelar</button></form>
                    </details>
                @endif
            </div></div>

            @if ($p->comissao)
                <div class="card"><div class="card-body small"><div class="fw-semibold mb-1">{{ $p->tipo === 'deliberacao' ? 'Mesa' : 'Comissão Eleitoral' }}</div>@foreach ($p->comissao as $n)<div>{{ $n }}</div>@endforeach</div></div>
            @endif
        </div>
    </div>
</div>
@endsection
