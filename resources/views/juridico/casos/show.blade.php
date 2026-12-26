@extends('layouts.main')
@section('title', $caso->numero . ' – Jurídico ASPRA-RN')
@php
    use App\Models\Juridico\Caso;
    use App\Models\Juridico\Documento;
    $etapas = array_keys(Caso::ETAPAS);
    $posAtual = array_search($caso->etapa, $etapas);
    $docs = $caso->documentos->sortByDesc('id');
@endphp
@section('content')
@include('juridico._nav')
<div class="container-fluid px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
        <div>
            <div class="text-muted small"><a href="{{ route('juridico.casos.index') }}">Casos</a> / {{ $caso->tipo->nome }}</div>
            <h4 class="mb-0">{{ $caso->numero }} · {{ $caso->titulo }}
                @if ($caso->sigiloso)<span class="badge text-bg-danger fs-6"><i class="bi bi-lock-fill"></i> Sigiloso</span>@endif</h4>
            <div class="small text-muted">Aberto por {{ $caso->autor?->name ?? '—' }} em {{ $caso->created_at->format('d/m/Y') }}
                @if ($caso->numero_processo) · Processo <strong>{{ $caso->numero_processo }}</strong>@endif
                @if ($caso->orgao) · {{ $caso->orgao }}@endif
                @if ($caso->casoPai) · Execução de <a href="{{ route('juridico.casos.show', $caso->casoPai) }}">{{ $caso->casoPai->numero }}</a>@endif</div>
        </div>
        @if ($caso->encerrado())
            <span class="badge text-bg-secondary fs-6">Encerrado · {{ $caso->resultadoDescricao() }}</span>
        @endif
    </div>

    {{-- Caminho do caso --}}
    <div class="d-flex flex-wrap gap-1 mb-3">
        @foreach (Caso::ETAPAS as $k => [$nome, $cor, $icone])
            @php $i = array_search($k, $etapas); @endphp
            <span class="badge rounded-pill {{ $i < $posAtual ? 'text-bg-light border' : ($i === $posAtual ? 'text-bg-' . $cor : 'bg-white text-muted border') }} px-3 py-2">
                <i class="bi {{ $i < $posAtual ? 'bi-check2' : $icone }}"></i> {{ $nome }}</span>
            @if (!$loop->last)<i class="bi bi-chevron-right text-muted align-self-center"></i>@endif
        @endforeach
    </div>

    @if ($linkTriagem)
        <div class="alert alert-success">
            <div class="fw-semibold mb-1">Link de triagem para {{ $linkTriagem['associado'] }} (vale até {{ $linkTriagem['expira'] }})</div>
            <div class="input-group mb-2"><input class="form-control" id="linkT" value="{{ $linkTriagem['url'] }}" readonly>
                <button class="btn btn-outline-primary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('linkT').value);this.innerText='Copiado'">Copiar</button></div>
            @if ($linkTriagem['celular'])
                <a target="_blank" rel="noopener" class="btn btn-primary btn-sm" href="https://wa.me/55{{ $linkTriagem['celular'] }}?text={{ rawurlencode('Olá! Aqui é o Jurídico da ASPRA PM/RN. Para darmos andamento ao seu atendimento, abra o link abaixo: é um sistema automático (não é uma pessoa) em que você confirma seu CPF, responde algumas perguntas e envia os documentos. Depois, os advogados da ASPRA analisam e entram em contato. Link: ' . $linkTriagem['url']) }}"><i class="bi bi-whatsapp"></i> Abrir no WhatsApp</a>
            @endif
            <div class="small mt-1">O link só aparece agora. Se perder, gere outro (o anterior deixa de valer).</div>
        </div>
    @endif

    @if ($caso->numero_processo || $caso->movimentos->isNotEmpty())
        <div class="card mb-3"><div class="card-header d-flex justify-content-between align-items-center"><span class="fw-semibold"><i class="bi bi-globe"></i> Dados públicos do processo <span class="small text-muted fw-normal">(o associado vê na Minha Página)</span></span>
            @if ($caso->numero_processo)<form method="POST" action="{{ route('juridico.casos.cnj', $caso) }}">@csrf<button class="btn btn-sm btn-outline-primary"><i class="bi bi-arrow-repeat"></i> Atualizar pelo CNJ</button></form>@endif</div>
            <div class="card-body small">
                @include('juridico.casos._dados_publicos', ['caso' => $caso, 'limite' => 8])
                @if ($caso->datajud_atualizado_em)<div class="text-muted mt-1">Consulta ao CNJ em {{ $caso->datajud_atualizado_em->format('d/m/Y H:i') }}{{ $caso->datajud_erro ? ' – ' . $caso->datajud_erro : '' }}</div>@endif
            </div></div>
    @endif

    @unless ($caso->sigiloso)
        <div class="mb-3">@include('ia._botao', ['funcao' => 'resumir_caso', 'rotulo' => 'Resumir o caso com IA', 'contextoTipo' => 'juridico_caso', 'contextoId' => $caso->id, 'pedeInstrucao' => true, 'placeholder' => 'Foco do resumo (opcional)'])</div>
    @endunless

    <div class="row g-3">
        <div class="col-xl-8">
            {{-- Associados --}}
            <div class="card mb-3"><div class="card-header d-flex justify-content-between"><span class="fw-semibold">Associados ({{ $caso->associados->count() }})</span></div>
                <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Nome</th><th>CPF</th><th>Graduação / matrícula</th><th>Celular</th><th>Papel</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($caso->associados as $a)
                        <tr>
                            <td><a href="{{ route('juridico.associados.show', $a) }}">{{ $a->nome }}</a>
                                @if ($a->desfiliado_em)<span class="badge text-bg-danger" title="Desfiliado em {{ $a->desfiliado_em->format('d/m/Y') }}">Desfiliado</span>@endif</td>
                            <td class="text-nowrap">{{ $a->cpfFormatado() }}</td>
                            <td class="small">{{ $a->graduacao }} {{ $a->matricula ? '· ' . $a->matricula : '' }}</td>
                            <td class="small text-nowrap">{{ $a->contato?->tel_celular }}</td>
                            <td class="small">{{ Caso::PAPEIS_ASSOCIADO[$a->pivot->papel] ?? $a->pivot->papel }}</td>
                            <td class="text-end text-nowrap">
                                @if ($podeAgir && !$caso->encerrado())
                                    <form method="POST" action="{{ route('juridico.casos.triagem', $caso) }}" class="d-inline">@csrf
                                        <input type="hidden" name="associado_id" value="{{ $a->id }}">
                                        <button class="btn btn-sm btn-outline-primary" title="Gerar link para o associado responder a triagem e enviar documentos"><i class="bi bi-link-45deg"></i> Link de triagem</button></form>
                                    <form method="POST" action="{{ route('juridico.casos.desvincular', [$caso, $a]) }}" class="d-inline" onsubmit="return confirm('Desvincular {{ $a->nome }} deste caso?')">@csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger" title="Desvincular"><i class="bi bi-x-lg"></i></button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-muted">Nenhum associado vinculado.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
                @if ($podeAgir && !$caso->encerrado())
                    <div class="card-footer"><form method="POST" action="{{ route('juridico.casos.vincular', $caso) }}" class="row g-2">@csrf
                        <div class="col-md-5"><input name="cpf" class="form-control form-control-sm" placeholder="CPF do associado" required></div>
                        <div class="col-md-4"><select name="papel" class="form-select form-select-sm">@foreach (Caso::PAPEIS_ASSOCIADO as $k => $v)<option value="{{ $k }}" @selected($caso->categoria === 'coletiva' ? $k === 'substituido' : $k === 'assistido')>{{ $v }}</option>@endforeach</select></div>
                        <div class="col-md-3"><button class="btn btn-sm btn-outline-primary w-100">Vincular</button></div>
                    </form></div>
                @endif
            </div>

            {{-- Triagens --}}
            @if ($caso->triagens->isNotEmpty())
                <div class="card mb-3"><div class="card-header fw-semibold">Triagem</div><div class="card-body">
                    @foreach ($caso->triagens->sortByDesc('id') as $t)
                        <details class="acao" @if ($loop->first && $t->status === 'respondida') open @endif>
                            <summary>{{ $t->associado->nome }} ·
                                @switch($t->status)
                                    @case('respondida') <span class="text-success">respondida em {{ $t->respondida_em->format('d/m/Y H:i') }}</span> @break
                                    @case('pendente') <span class="text-warning">aguardando resposta (vale até {{ $t->expira_em->format('d/m/Y') }}){{ $t->aberta_em ? ' · link já aberto' : '' }}</span> @break
                                    @default <span class="text-muted">cancelada</span>
                                @endswitch
                            </summary>
                            @if ($t->status === 'respondida')
                                <dl class="row mb-0 small">
                                    @foreach ($t->respostas ?? [] as $r)
                                        <dt class="col-md-5">{{ $r['pergunta'] }}</dt><dd class="col-md-7">{{ $r['resposta'] !== '' ? $r['resposta'] : '—' }}</dd>
                                    @endforeach
                                </dl>
                                @if ($t->depoimento)<div class="mt-2"><div class="small text-muted">Relato do associado</div><div style="white-space:pre-line">{{ $t->depoimento }}</div></div>@endif
                            @endif
                        </details>
                    @endforeach
                </div></div>
            @endif

            {{-- Documentos --}}
            <div class="card mb-3" id="documentos"><div class="card-header fw-semibold">Documentos</div>
                @if ($checklist->isNotEmpty())
                    <div class="card-body border-bottom pb-2">
                        <div class="small text-muted mb-1">Documentos exigidos para este tipo de caso</div>
                        <div class="d-flex flex-wrap gap-2">
                            @foreach ($checklist as $item)
                                <span class="badge {{ $item['documentos']->isNotEmpty() ? 'text-bg-success' : 'text-bg-light border text-danger' }}">
                                    <i class="bi {{ $item['documentos']->isNotEmpty() ? 'bi-check-circle' : 'bi-circle' }}"></i> {{ $item['nome'] }}</span>
                            @endforeach
                        </div>
                    </div>
                @endif
                <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Documento</th><th>Tipo</th><th>Enviado</th><th>Situação</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($docs as $d)
                        <tr class="{{ $d->status === 'cancelado' ? 'text-decoration-line-through text-muted' : '' }}">
                            <td><a href="{{ route('juridico.documentos.baixar', [$d, 'ver' => 1]) }}" target="_blank">{{ $d->titulo }}</a>
                                <div class="small text-muted">{{ $d->tamanhoLegivel() }}{{ $d->exigido ? ' · atende: ' . $d->exigido : '' }}{{ $d->visivel_associado ? ' · visível ao associado' : '' }}</div></td>
                            <td class="small">{{ $d->categoriaDescricao() }}</td>
                            <td class="small">{{ $d->enviado_pelo_associado ? 'pelo associado' : ($d->autor?->name ?? '—') }}<div class="text-muted">{{ $d->created_at->format('d/m/Y H:i') }}</div></td>
                            <td class="small">
                                @if ($d->ehPeca() || $d->assinaturas->isNotEmpty())
                                    @if ($d->status === 'assinado')<span class="badge text-bg-success">Assinada</span>
                                    @elseif ($d->status === 'rascunho')<span class="badge text-bg-warning">Rascunho</span>@endif
                                    @foreach ($d->assinaturas as $s)<div>{{ $s->nome }} ({{ $s->papel }}) · {{ $s->assinado_em->format('d/m H:i') }}</div>@endforeach
                                @elseif ($d->status === 'cancelado')<span title="{{ $d->cancelado_motivo }}">Cancelado</span>
                                @else — @endif
                            </td>
                            <td class="text-end text-nowrap">
                                <a class="btn btn-sm btn-outline-secondary" href="{{ route('juridico.documentos.baixar', $d) }}" title="Baixar"><i class="bi bi-download"></i></a>
                                @if ($podeAgir && $d->status !== 'cancelado' && !$caso->encerrado())
                                    @if ($d->ehPeca() && $d->status === 'rascunho' && auth()->user()->hasAnyRole(['advogado', 'estagiario']) && !$d->assinaturas->contains('user_id', auth()->id()))
                                        <button class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#ass{{ $d->id }}" title="Assinar"><i class="bi bi-pen"></i></button>
                                    @endif
                                    <button class="btn btn-sm btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#can{{ $d->id }}" title="Cancelar"><i class="bi bi-x-lg"></i></button>
                                @endif
                            </td>
                        </tr>
                        @if ($podeAgir && $d->status !== 'cancelado')
                            <tr class="collapse" id="ass{{ $d->id }}"><td colspan="5">
                                <form method="POST" action="{{ route('juridico.documentos.assinar', $d) }}" class="row g-2 align-items-center">@csrf
                                    <div class="col-md-7 small">Assinar como {{ auth()->user()->name }}{{ auth()->user()->ehEstagiario() ? ' (estagiário — a peça só vale com a assinatura de um advogado)' : '' }}. Confirme com sua senha:</div>
                                    <div class="col-md-3"><input type="password" name="senha" class="form-control form-control-sm" required autocomplete="current-password"></div>
                                    <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Assinar</button></div>
                                </form></td></tr>
                            <tr class="collapse" id="can{{ $d->id }}"><td colspan="5">
                                <form method="POST" action="{{ route('juridico.documentos.cancelar', $d) }}" class="row g-2">@csrf
                                    <div class="col-md-9"><input name="motivo" class="form-control form-control-sm" placeholder="Motivo do cancelamento (o arquivo continua no histórico)" required minlength="5"></div>
                                    <div class="col-md-3"><button class="btn btn-sm btn-danger w-100">Cancelar documento</button></div>
                                </form></td></tr>
                        @endif
                    @empty
                        <tr><td colspan="5" class="text-muted">Nenhum documento ainda.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>

                @if ($podeAgir && !$caso->encerrado())
                    <div class="card-footer">
                        <details class="acao"><summary><i class="bi bi-upload"></i> Juntar documento</summary>
                            <form method="POST" action="{{ route('juridico.documentos.store', $caso) }}" enctype="multipart/form-data" class="row g-2">@csrf
                                <div class="col-md-6"><input type="file" name="arquivos[]" multiple class="form-control" required></div>
                                <div class="col-md-6"><input name="titulo" class="form-control" placeholder="Título (se vazio, usa o nome do arquivo)"></div>
                                <div class="col-md-4"><select name="categoria" class="form-select">@foreach (Documento::CATEGORIAS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                                <div class="col-md-5"><select name="exigido" class="form-select"><option value="">Atende a qual documento exigido? (opcional)</option>@foreach ($checklist as $item)<option>{{ $item['nome'] }}</option>@endforeach</select></div>
                                <div class="col-md-3 d-flex align-items-center"><div class="form-check"><input type="checkbox" name="visivel_associado" value="1" class="form-check-input" id="vis"><label for="vis" class="form-check-label small">Visível ao associado</label></div></div>
                                <div class="col-12 small text-muted">PDF, imagem, Word, áudio ou vídeo, até {{ config('juridico.max_upload_mb') }} MB cada. Peças entram como rascunho até a assinatura de um advogado.</div>
                                <div class="col-12"><button class="btn btn-primary">Juntar</button></div>
                            </form>
                        </details>
                        @if ($modelos->isNotEmpty())
                            <details class="acao"><summary><i class="bi bi-file-earmark-word"></i> Gerar peça a partir de modelo</summary>
                                <form method="POST" action="{{ route('juridico.documentos.peca', $caso) }}" class="row g-2">@csrf
                                    <div class="col-md-6"><label class="form-label small">Modelo</label><select name="modelo_id" class="form-select" required>@foreach ($modelos as $m)<option value="{{ $m->id }}">{{ $m->nome }} (v{{ $m->versao }}){{ $m->arquivo_visual_law ? ' · tem Visual Law' : '' }}</option>@endforeach</select></div>
                                    <div class="col-md-6"><label class="form-label small">Dados de qual associado</label><select name="associado_id" class="form-select">@foreach ($caso->associados as $a)<option value="{{ $a->id }}">{{ $a->nome }}</option>@endforeach</select></div>
                                    <div class="col-md-6"><label class="form-label small">Advogado que assina</label><select name="advogado_id" class="form-select"><option value="">Advogado responsável pelo caso</option>@foreach ($advogados as $u)<option value="{{ $u->id }}">{{ $u->name }} – {{ $u->oabFormatada() }}</option>@endforeach</select></div>
                                    <div class="col-md-6"><label class="form-label small">Versão</label><select name="versao" class="form-select"><option value="ambas">Word e Visual Law</option><option value="word">Só Word</option><option value="visual_law">Só Visual Law</option></select></div>
                                    <div class="col-12"><button class="btn btn-primary">Gerar peça</button></div>
                                </form>
                            </details>
                        @endif
                        @if (app(\App\Services\Ia\IaService::class)->pode(auth()->user(), 'redigir_peca') && !$caso->sigiloso)
                            <details class="acao" id="peca-ia"><summary><i class="bi bi-stars"></i> Redigir peça com IA</summary>
                                <div class="alert alert-info small py-2 mt-2"><i class="bi bi-shield-lock"></i> Os dados pessoais do associado <strong>não vão para a IA</strong>: ela escreve com os campos (${associado.nome}, ${associado.cpf}...) e o sistema da ASPRA troca pelos dados do cadastro aqui dentro. Confira tudo antes de assinar.</div>
                                <div class="row g-2" id="pia-campos">
                                    <div class="col-md-6"><label class="form-label small">Modelo de base (opcional)</label><select id="pia-modelo" class="form-select form-select-sm"><option value="">Sem modelo – a IA segue o pedido</option>@foreach ($modelos as $m)<option value="{{ $m->id }}">{{ $m->nome }}{{ $m->conteudo_html && !$m->arquivo_word ? ' (texto)' : '' }}</option>@endforeach</select></div>
                                    <div class="col-md-6"><label class="form-label small">Dados de qual associado</label><select id="pia-associado" class="form-select form-select-sm">@foreach ($caso->associados as $a)<option value="{{ $a->id }}">{{ $a->nome }}</option>@endforeach</select></div>
                                    <div class="col-md-6"><label class="form-label small">Advogado que assina</label><select id="pia-advogado" class="form-select form-select-sm"><option value="">Advogado responsável pelo caso</option>@foreach ($advogados as $u)<option value="{{ $u->id }}">{{ $u->name }} – {{ $u->oabFormatada() }}</option>@endforeach</select></div>
                                    <div class="col-12"><label class="form-label small">Que peça a IA deve redigir</label><textarea id="pia-instrucao" rows="2" class="form-control form-control-sm" maxlength="6000" placeholder="Ex.: Cumprimento individual de sentença da ACP das promoções, pedindo a retroação das promoções a Cabo e 3º Sargento, com tutela de urgência."></textarea></div>
                                    <div class="col-12"><label class="form-label small">Fatos e detalhes (opcional)</label><textarea id="pia-fatos" rows="3" class="form-control form-control-sm" maxlength="20000" placeholder="Datas, números de portaria, valores, o que aconteceu… (sem colocar CPF, RG ou endereço: o sistema já preenche)"></textarea></div>
                                    @if (\App\Models\IaConfiguracao::atual()->podeLiberar(auth()->user()))
                                        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="pia-liberar" onchange="document.getElementById('pia-motivo').classList.toggle('d-none', !this.checked)">
                                            <label class="form-check-label small" for="pia-liberar"><i class="bi bi-unlock"></i> Liberar os dados pessoais deste associado para a IA nesta peça</label></div>
                                            <input id="pia-motivo" class="form-control form-control-sm mt-1 d-none" maxlength="500" placeholder="Motivo da liberação (fica na auditoria com o seu nome)"></div>
                                    @endif
                                    <div class="col-12 d-flex gap-2 align-items-center"><button type="button" class="btn btn-primary btn-sm" id="pia-gerar"><i class="bi bi-stars"></i> Redigir</button><span class="small text-muted" id="pia-status"></span></div>
                                </div>
                                <form method="POST" action="{{ route('juridico.pecaia.salvar', $caso) }}" class="mt-3 d-none" id="pia-form">@csrf
                                    <div class="alert alert-warning small py-1" id="pia-aviso"></div>
                                    <div class="row g-2 mb-2">
                                        <div class="col-md-6"><label class="form-label small">Título</label><input name="titulo" id="pia-titulo" class="form-control form-control-sm" required maxlength="180"></div>
                                        <div class="col-md-6"><label class="form-label small">Papel timbrado (modelo Word com o campo ${corpo})</label><select name="timbre_id" class="form-select form-select-sm"><option value="">Sem timbre (Word padrão de peça)</option>@foreach ($modelos->filter(fn ($m) => $m->arquivo_word) as $m)<option value="{{ $m->id }}">{{ $m->nome }}</option>@endforeach</select></div>
                                    </div>
                                    @include('protocolo.partials.editor', ['nome' => 'conteudo', 'valor' => ''])
                                    <div class="d-flex flex-wrap gap-2 mt-2 align-items-center">
                                        <button name="acao" value="caso" class="btn btn-success btn-sm"><i class="bi bi-file-earmark-word"></i> Guardar no caso (rascunho em Word)</button>
                                        @hasanyrole('advogado|presidente|admin')
                                            <select name="categoria" class="form-select form-select-sm w-auto">@foreach (\App\Models\Juridico\Modelo::CATEGORIAS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                                            <button name="acao" value="modelo" class="btn btn-outline-primary btn-sm"><i class="bi bi-bookmark-plus"></i> Guardar como modelo</button>
                                        @endhasanyrole
                                    </div>
                                    <div class="small text-muted mt-1">Ao guardar como modelo, os dados deste associado voltam a ser campos ${...}, para o modelo servir a outros casos.</div>
                                </form>
                                <script>
                                    document.getElementById('pia-gerar').addEventListener('click', async function () {
                                        const st = document.getElementById('pia-status'); this.disabled = true; st.textContent = 'A IA está redigindo… (pode levar até 2 minutos)';
                                        try {
                                            const r = await fetch(@json(route('juridico.pecaia.gerar', $caso)), {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token())},
                                                body: JSON.stringify({modelo_id: document.getElementById('pia-modelo').value || null, associado_id: document.getElementById('pia-associado').value || null,
                                                    advogado_id: document.getElementById('pia-advogado').value || null, instrucao: document.getElementById('pia-instrucao').value, fatos: document.getElementById('pia-fatos').value,
                                                    liberar_dados: !!(document.getElementById('pia-liberar') && document.getElementById('pia-liberar').checked), motivo_liberacao: document.getElementById('pia-motivo') ? document.getElementById('pia-motivo').value : null})});
                                            const j = await r.json();
                                            if (!r.ok) { st.textContent = j.erro || j.message || 'Não foi possível.'; return; }
                                            st.textContent = '';
                                            document.getElementById('editor_conteudo').innerHTML = j.html;
                                            const sel = document.getElementById('pia-modelo');
                                            document.getElementById('pia-titulo').value = sel.value ? sel.options[sel.selectedIndex].text.replace(' (texto)', '') : 'Peça';
                                            document.getElementById('pia-aviso').textContent = j.aviso + (j.faltando.length ? ' Sem dado no cadastro (saíram como ________): ' + j.faltando.join(', ') + '.' : '');
                                            document.getElementById('pia-form').classList.remove('d-none');
                                        } catch (e) { st.textContent = 'Sem resposta. Tente de novo.'; } finally { this.disabled = false; }
                                    });
                                </script>
                            </details>
                        @endif
                    </div>
                @endif
            </div>

            {{-- Pasta para protocolo --}}
            <div class="card mb-3" id="protocolo"><div class="card-header d-flex justify-content-between align-items-center">
                <span class="fw-semibold">Pasta para protocolo</span>
                @if ($pasta->isNotEmpty())<a href="{{ route('juridico.documentos.zip', $caso) }}" class="btn btn-sm btn-dark"><i class="bi bi-file-zip"></i> Baixar pasta (.zip)</a>@endif
            </div>
                <div class="card-body">
                    @if ($pasta->isNotEmpty())
                        <ol class="mb-3">
                            @foreach ($pasta as $d)
                                <li>{{ $d->nome_protocolo }} <span class="text-muted small">({{ $d->tamanhoLegivel() }})</span>
                                    @foreach ($d->avisos as $av)<span class="badge text-bg-warning">{{ $av }}</span>@endforeach</li>
                            @endforeach
                        </ol>
                    @else
                        <p class="text-muted small">Escolha abaixo os documentos e a ordem em que serão juntados no protocolo (PJe ou órgão).</p>
                    @endif
                    @if ($podeAgir && $docs->where('status', '!=', 'cancelado')->isNotEmpty())
                        <details class="acao"><summary>Organizar a pasta</summary>
                            <form method="POST" action="{{ route('juridico.documentos.organizar', $caso) }}">@csrf
                                <div class="small text-muted mb-2">Número = posição na pasta. Em branco = fica fora.</div>
                                @foreach ($docs->where('status', '!=', 'cancelado')->sortBy(fn ($d) => [$d->ordem_protocolo ?? 999, $d->id]) as $d)
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <input type="number" min="1" max="999" name="ordem[{{ $d->id }}]" value="{{ $d->incluir_protocolo ? $d->ordem_protocolo : '' }}" class="form-control form-control-sm" style="width:5rem">
                                        <span class="small">{{ $d->titulo }} <span class="text-muted">· {{ $d->categoriaDescricao() }}</span></span>
                                    </div>
                                @endforeach
                                <button class="btn btn-sm btn-primary mt-2">Salvar ordem</button>
                            </form>
                        </details>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            {{-- Ações --}}
            @if ($podeAgir)
                <div class="card mb-3"><div class="card-body">
                    @if (!$caso->encerrado())
                        <form method="POST" action="{{ route('juridico.casos.etapa', $caso) }}" class="mb-2">@csrf
                            <label class="form-label small fw-semibold">Mudar etapa</label>
                            <div class="input-group input-group-sm mb-1">
                                <select name="etapa" class="form-select">@foreach (Caso::ETAPAS as $k => [$v])@continue($k === 'encerrado')<option value="{{ $k }}" @selected($k === ($etapas[$posAtual + 1] ?? $caso->etapa))>{{ $v }}</option>@endforeach</select>
                                <button class="btn btn-outline-primary">Mudar</button>
                            </div>
                            <input name="observacao" class="form-control form-control-sm mb-1" placeholder="Observação (opcional)">
                            <div class="form-check small"><input type="checkbox" name="visivel_associado" value="1" checked class="form-check-input" id="ve"><label class="form-check-label" for="ve">O associado pode ver esta mudança</label></div>
                        </form>
                        <details class="acao"><summary class="text-danger">Encerrar caso</summary>
                            <form method="POST" action="{{ route('juridico.casos.encerrar', $caso) }}">@csrf
                                <select name="resultado" class="form-select form-select-sm mb-1" required><option value="">Resultado…</option>@foreach (Caso::RESULTADOS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                                <input name="observacao" class="form-control form-control-sm mb-1" placeholder="Observação">
                                <button class="btn btn-sm btn-danger">Encerrar</button>
                            </form>
                        </details>
                        <details class="acao"><summary>Editar dados do caso</summary>
                            <form method="POST" action="{{ route('juridico.casos.update', $caso) }}">@csrf @method('PUT')
                                <input name="titulo" value="{{ $caso->titulo }}" class="form-control form-control-sm mb-1" required>
                                <input name="numero_processo" value="{{ $caso->numero_processo }}" class="form-control form-control-sm mb-1" placeholder="Nº do processo">
                                <input name="orgao" value="{{ $caso->orgao }}" class="form-control form-control-sm mb-1" placeholder="Vara / órgão / colegiado">
                                <input name="classe" value="{{ $caso->classe }}" class="form-control form-control-sm mb-1" placeholder="Classe (ex.: Procedimento Comum Cível)">
                                <input name="instancia" value="{{ $caso->instancia }}" list="instancias" class="form-control form-control-sm mb-1" placeholder="Instância">
                                <datalist id="instancias">@foreach (\App\Models\Juridico\Caso::INSTANCIAS as $i)<option value="{{ $i }}">@endforeach</datalist>
                                <input name="magistrado" value="{{ $caso->magistrado }}" class="form-control form-control-sm mb-1" placeholder="Magistrado / relator responsável">
                                <input name="ultima_movimentacao" class="form-control form-control-sm mb-1" placeholder="Nova movimentação (opcional – o associado vê)">
                                <input name="protocolo_aspra" value="{{ $caso->protocolo_aspra }}" class="form-control form-control-sm mb-1" placeholder="Protocolo ASPRA">
                                <select name="responsaveis[]" multiple size="4" class="form-select form-select-sm mb-1">@foreach ($equipe as $u)<option value="{{ $u->id }}" @selected($caso->responsaveis->contains($u))>{{ $u->name }}</option>@endforeach</select>
                                <textarea name="resumo" rows="3" class="form-control form-control-sm mb-1" placeholder="Resumo">{{ $caso->resumo }}</textarea>
                                <div class="form-check small mb-1"><input type="checkbox" name="sigiloso" value="1" class="form-check-input" id="sg" @checked($caso->sigiloso)><label for="sg" class="form-check-label">Sigiloso</label></div>
                                <button class="btn btn-sm btn-primary">Salvar</button>
                            </form>
                        </details>
                    @else
                        <form method="POST" action="{{ route('juridico.casos.reabrir', $caso) }}">@csrf
                            <label class="form-label small fw-semibold">Reabrir caso</label>
                            <input name="motivo" class="form-control form-control-sm mb-1" placeholder="Motivo" required minlength="5">
                            <button class="btn btn-sm btn-outline-warning">Reabrir</button>
                        </form>
                    @endif
                </div></div>
            @endif

            <div class="card mb-3"><div class="card-body small">
                <div class="fw-semibold mb-1">Responsáveis</div>
                @forelse ($caso->responsaveis as $u)<div>{{ $u->name }} <span class="text-muted">· {{ $u->pivot->papel }}{{ $u->oab ? ' · ' . $u->oabFormatada() : '' }}</span></div>@empty<div class="text-muted">Nenhum.</div>@endforelse
                @if ($podeDistribuir ?? false)
                    <details class="acao mt-2" id="distribuir"><summary><i class="bi bi-people"></i> Distribuir o caso (coordenação)</summary>
                        <form method="POST" action="{{ route('juridico.casos.distribuir', $caso) }}">@csrf
                            <select name="responsaveis[]" multiple size="5" class="form-select form-select-sm mb-1">@foreach ($equipe as $u)<option value="{{ $u->id }}" @selected($caso->responsaveis->contains($u))>{{ $u->name }}</option>@endforeach</select>
                            <div class="text-muted mb-1">Segure Ctrl para marcar mais de um. Fica no histórico do caso.</div>
                            <button class="btn btn-sm btn-primary">Salvar distribuição</button>
                        </form>
                    </details>
                @endif
                @if ($caso->resumo)<div class="fw-semibold mt-2 mb-1">Resumo</div><div style="white-space:pre-line">{{ $caso->resumo }}</div>@endif
                @if ($caso->execucoes->isNotEmpty())
                    <div class="fw-semibold mt-2 mb-1">Execuções individuais ({{ $caso->execucoes->count() }})</div>
                    @foreach ($caso->execucoes->take(10) as $e)<div><a href="{{ route('juridico.casos.show', $e) }}">{{ $e->numero }}</a> · {{ $e->etapaDescricao() }}</div>@endforeach
                @endif
                @if ($caso->categoria === 'coletiva' && $podeAgir)<a href="{{ route('juridico.casos.create', ['pai' => $caso->id]) }}" class="btn btn-sm btn-outline-primary mt-2">Abrir execução individual</a>@endif
            </div></div>

            <div class="card"><div class="card-header fw-semibold">Andamento</div><div class="card-body">
                @if ($podeAgir && !$caso->encerrado())
                    <form method="POST" action="{{ route('juridico.casos.nota', $caso) }}" class="mb-3">@csrf
                        <textarea name="texto" rows="2" class="form-control form-control-sm mb-1" placeholder="Anotação" required></textarea>
                        <div class="d-flex justify-content-between align-items-center">
                            <div class="form-check small"><input type="checkbox" name="visivel_associado" value="1" class="form-check-input" id="vn"><label class="form-check-label" for="vn">Visível ao associado</label></div>
                            <button class="btn btn-sm btn-outline-primary">Anotar</button>
                        </div>
                    </form>
                @endif
                @foreach ($caso->andamentos->sortByDesc('id') as $an)
                    <div class="border-start border-3 ps-2 mb-2 {{ $an->visivel_associado ? 'border-success' : 'border-secondary' }}">
                        <div class="small text-muted">{{ $an->created_at->format('d/m/Y H:i') }} · {{ $an->user_nome ?? 'Associado' }}
                            @if ($an->visivel_associado)<i class="bi bi-eye text-success" title="Visível ao associado"></i>@endif</div>
                        <div class="small" style="white-space:pre-line">{{ $an->descricao }}</div>
                    </div>
                @endforeach
            </div></div>
        </div>
    </div>
</div>
@endsection
