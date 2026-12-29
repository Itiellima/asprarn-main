@extends('layouts.main')

@section('title', 'ASPRA-RN - Reuniões por vídeo')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4">
        @if ($tipos === ['saude'])
        <h3><i class="bi bi-camera-video"></i> Atendimentos por vídeo</h3>
        <p class="text-muted small mb-3">Atendimento por vídeo com associados e dependentes, privado entre você e o atendido. O atendido entra pelo link e aguarda na sala de espera até você aceitar.</p>
        @else
        <h3><i class="bi bi-people"></i> Reuniões por vídeo</h3>
        <p class="text-muted small mb-3">Reuniões fechadas, só com os convidados: Diretoria e Conselhos, setores e regionais, conveniadas e Jurídico. Quem é de fora entra com nome, CPF e código e aguarda na sala de espera até você aceitar.</p>
        @endif
        @if ($usoGravacoes)
            <p class="small text-muted"><i class="bi bi-hdd"></i> Espaço das gravações: atendimentos {{ \App\Services\Whatsapp\ArquivoAtendimento::tamanho($usoGravacoes['atendimentos']) }} · reuniões {{ \App\Services\Whatsapp\ArquivoAtendimento::tamanho($usoGravacoes['reunioes']) }}. Não há prazo: elas ficam guardadas até alguém excluir.</p>
        @endif
        @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

        @if ($tipos && $pediuPreparada)
            @if ($preparada)
                <div class="alert alert-info small"><i class="bi bi-stars"></i> <b>Reunião preparada pelo Claude.</b> Ela ainda não foi marcada: confira os campos abaixo e clique em "Marcar e convidar participantes".</div>
            @else
                <div class="alert alert-warning small">Esta reunião preparada pelo Claude venceu ou foi pedida por outra pessoa. Preencha os campos abaixo ou peça de novo.</div>
            @endif
        @endif
        @if ($tipos)
            <form method="POST" action="{{ route('reunioes.store') }}" class="card shadow-sm mb-4" id="nova-reuniao">@csrf
                <div class="card-header" style="background:#0a499c;color:#fff"><b><i class="bi bi-plus-circle"></i> Marcar reunião</b></div>
                <div class="card-body row g-2">
                    <div class="col-md-6 r-campo" data-tipos="diretoria setor convenio juridico"><label class="form-label small">Assunto</label><input name="titulo" class="form-control form-control-sm" maxlength="200" value="{{ old('titulo', $preparada['titulo'] ?? '') }}" placeholder="Ex.: Reunião com os diretores das regionais"></div>
                    <div class="col-md-3"><label class="form-label small">Tipo</label>
                        <select name="tipo" id="r-tipo" class="form-select form-select-sm">@foreach ($tipos as $k)<option value="{{ $k }}" @selected(old('tipo', $preparada['tipo'] ?? null) === $k)>{{ \App\Models\Reuniao\Reuniao::TIPOS[$k] }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label small">Data e hora</label><input type="datetime-local" name="inicio_previsto" class="form-control form-control-sm" value="{{ old('inicio_previsto', $preparada['inicio_previsto'] ?? now()->addDay()->setTime(9, 0)->format('Y-m-d\TH:i')) }}"></div>

                    <div class="col-md-6 r-campo" data-tipos="setor"><label class="form-label small">Setor</label>
                        <select name="unidade_id" class="form-select form-select-sm">@if (auth()->user()->hasAnyRole(['presidente', 'presidente_deliberativo']))<option value="">— nenhum —</option>@endif
                            @foreach ($setores as $s)<option value="{{ $s->id }}" @selected(old('unidade_id', $preparada['unidade_id'] ?? null) == $s->id)>{{ $s->rotulo() }}</option>@endforeach</select></div>
                    @if (auth()->user()->hasAnyRole(['presidente', 'presidente_deliberativo']))
                        <div class="col-md-3 r-campo" data-tipos="setor diretoria"><label class="form-label small">Regional (opcional)</label>
                            <select name="regional_id" class="form-select form-select-sm"><option value="">—</option>@foreach ($regionais as $rg)<option value="{{ $rg->id }}">{{ $rg->nome }}</option>@endforeach</select></div>
                    @endif
                    <div class="col-md-9 r-campo" data-tipos="juridico"><label class="form-label small">Caso do Jurídico</label>
                        <select name="caso_id" class="form-select form-select-sm"><option value="">Escolha o caso…</option>@foreach ($casos as $c)<option value="{{ $c->id }}" @selected(old('caso_id', $preparada['caso_id'] ?? null) == $c->id)>{{ $c->numero }} – {{ \Illuminate\Support\Str::limit($c->titulo, 80) }}</option>@endforeach</select>
                        <div class="form-text">A reunião fica ligada ao caso, com o mesmo sigilo, e é registrada no andamento.</div></div>

                    <div class="col-12 r-campo" data-tipos="saude">
                        <div class="alert alert-info small mb-2"><i class="bi bi-shield-lock"></i> <b>Atendimento privado.</b> Só você e o atendido veem este atendimento. A ASPRA não vê nomes, horários nem conteúdo; sabe apenas quantos atendimentos houve no mês. Não há ata, relatório nem gravação: as suas anotações ficam com você, fora do sistema.</div>
                        <div class="row g-2">
                            <div class="col-md-4"><label class="form-label small">CPF do associado (titular)</label><input name="associado_cpf" class="form-control form-control-sm" maxlength="14" value="{{ old('associado_cpf') }}" placeholder="000.000.000-00"><div class="form-text">O sistema só confirma se é associado.</div></div>
                            <div class="col-md-3"><label class="form-label small">Quem será atendido</label><select name="atendido" id="r-atendido" class="form-select form-select-sm"><option value="titular">O próprio associado</option><option value="dependente" @selected(old('atendido') === 'dependente')>Dependente do associado</option></select></div>
                            <div class="col-md-5 r-dep"><label class="form-label small">Nome do dependente</label><input name="dependente_nome" class="form-control form-control-sm" maxlength="200" value="{{ old('dependente_nome') }}"></div>
                            <div class="col-md-3 offset-md-4 r-dep"><label class="form-label small">Parentesco</label><input name="parentesco" class="form-control form-control-sm" maxlength="50" value="{{ old('parentesco') }}" placeholder="Ex.: filha, cônjuge"></div>
                            <div class="col-md-5 r-dep"><label class="form-label small">CPF do dependente (se tiver)</label><input name="dependente_cpf" class="form-control form-control-sm" maxlength="14" value="{{ old('dependente_cpf') }}"><div class="form-text">O dependente entra com nome, CPF e um código, e o titular também pode acompanhar.</div></div>
                        </div>
                    </div>
                    <div class="col-md-4 r-campo" data-tipos="diretoria setor convenio juridico"><label class="form-label small">Tamanho</label>
                        <select name="modo" id="r-modo" class="form-select form-select-sm">
                            <option value="sistema" @selected(old('modo') !== 'ampla')>Até {{ \App\Models\Reuniao\Reuniao::LIMITE_SISTEMA }} pessoas (dentro do sistema)</option>
                            <option value="ampla" @selected(old('modo') === 'ampla')>Ampla, até {{ \App\Models\Reuniao\Reuniao::LIMITE_AMPLA }} pessoas</option>
                        </select></div>
                    <div class="col-md-8 r-campo" data-tipos="diretoria setor convenio juridico" id="r-link">
                        @if ($servidorProprio)
                            <div class="small text-success mt-4"><i class="bi bi-check-circle"></i> A reunião ampla usa o servidor de vídeo da ASPRA (o link é criado sozinho).</div>
                        @else
                            <label class="form-label small">Link da videochamada (Google Meet, Zoom…)</label><input name="link_externo" class="form-control form-control-sm" value="{{ old('link_externo') }}" placeholder="https://meet.google.com/...">
                            <div class="form-text">Enquanto a ASPRA não tiver servidor de vídeo próprio. Presença, sala de espera, votação e ata continuam aqui no sistema.</div>
                        @endif
                    </div>
                    <div class="col-12 r-campo" data-tipos="diretoria setor convenio juridico"><textarea name="pauta" class="form-control form-control-sm" rows="2" maxlength="5000" placeholder="Pauta (opcional)">{{ old('pauta', $preparada['pauta'] ?? '') }}</textarea></div>
                    <div class="col-12 small r-campo" data-tipos="diretoria setor convenio juridico"><label><input type="checkbox" name="gravacao_permitida" value="1" id="r-grav" @checked(old('gravacao_permitida'))> Permitir pedir gravação durante a reunião (só grava se <b>todos</b> os presentes concordarem na hora)</label>
                        <div class="text-muted r-campo" data-tipos="juridico">No Jurídico, a gravação vem desligada. Marque só se for realmente necessário.</div></div>
                </div>
                <div class="card-footer text-end"><button class="btn btn-sm btn-primary"><i class="bi bi-calendar-plus"></i> Marcar e convidar participantes</button></div>
            </form>
        @endif

        <h5 class="mb-2">Reuniões</h5>
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead class="table-light"><tr><th>Quando</th><th>Reunião</th><th>Tipo</th><th>Participantes</th><th>Situação</th><th></th></tr></thead>
                <tbody>
                @forelse ($lista as $r)
                    <tr>
                        <td class="small">{{ $r->inicio_previsto?->format('d/m/Y H:i') ?? '—' }}</td>
                        <td><b>{{ $r->titulo }}</b>
                            @if ($r->privada() && $r->criada_por === auth()->id())<div class="small">com {{ $r->participantes()->where('papel', '!=', 'organizador')->get()->map(fn ($x) => $x->nome . ($x->parentesco ? ' (' . $x->parentesco . ')' : ''))->join(', ') }}</div>@endif
                            <div class="small text-muted">{{ $r->caso ? 'Caso ' . $r->caso->numero : ($r->unidade?->rotulo() ?? '') }} @if ($r->modo === 'ampla')· ampla @endif · por {{ $r->criador?->name }}</div></td>
                        <td class="small">{{ \App\Models\Reuniao\Reuniao::TIPOS[$r->tipo] }}</td>
                        <td class="small">{{ $r->participantes_count }}</td>
                        <td><span class="badge text-bg-{{ \App\Models\Reuniao\Reuniao::STATUS[$r->status][1] }}">{{ \App\Models\Reuniao\Reuniao::STATUS[$r->status][0] }}</span></td>
                        <td class="text-end text-nowrap">
                            @unless ($r->encerrada())<a href="{{ route('reuniao.sala', $r->codigo) }}" class="btn btn-sm btn-success"><i class="bi bi-camera-video"></i> Entrar</a>@endunless
                            <a href="{{ route('reunioes.show', $r) }}" class="btn btn-sm btn-outline-primary">Abrir</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted small">Nenhuma reunião ainda.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $lista->links() }}
    </div>
    <script>
        (function () {
            const tipo = document.getElementById('r-tipo'); if (!tipo) return;
            const mostrar = () => {
                document.querySelectorAll('.r-campo').forEach((el) => el.classList.toggle('d-none', !el.dataset.tipos.split(' ').includes(tipo.value)));
                const modo = document.getElementById('r-modo'); document.getElementById('r-link').classList.toggle('d-none', modo.value !== 'ampla' || tipo.value === 'saude');
                const at = document.getElementById('r-atendido'); document.querySelectorAll('.r-dep').forEach((el) => el.classList.toggle('d-none', !at || at.value !== 'dependente'));
            };
            tipo.addEventListener('change', mostrar); document.getElementById('r-modo').addEventListener('change', mostrar);
            if (document.getElementById('r-atendido')) document.getElementById('r-atendido').addEventListener('change', mostrar); mostrar();
        })();
    </script>
@endsection
