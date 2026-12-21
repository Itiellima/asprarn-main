@extends('layouts.main')

@section('title', 'ASPRA-RN - Folha ' . $folha->competenciaDescricao())

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    @php
        $real = fn ($v) => $v === null ? '—' : 'R$ ' . number_format((float) $v, 2, ',', '.');
        // A ficha do associado é do painel administrativo (o perfil financeiro não abre)
        $podeVerFicha = auth()->user()->hasAnyRole(['presidente', 'admin', 'moderador']);
        $ficha = fn ($id) => $id && $podeVerFicha ? route('associado.show', $id) : '#';
        $mascara = fn ($cpf) => strlen((string) $cpf) === 11 ? '***.' . substr($cpf, 3, 3) . '.' . substr($cpf, 6, 3) . '-**' : $cpf;
        $limite = 200;
        $atraso = (float) ($folha->valor_repasse_atraso ?? app(\App\Services\Consignacao\FolhaConsignacaoService::class)->repasseEmAtraso($folha));

        // Pontos de atenção, do mais importante para o menos
        $pontos = [
            ['sairam', 'Saíram da folha', $c['sairam']->count(), 'danger', 'bi-person-dash',
                $c['anterior'] ? 'Eram descontados em ' . $c['anterior']->competenciaDescricao() . ' e não estão nesta folha. Pode ser desfiliação no Consig.' : 'Sem folha anterior confirmada para comparar.'],
            ['desfiliados', 'Desfiliados ainda descontados', $c['desfiliados_descontados']->count(), 'danger', 'bi-exclamation-octagon',
                'Estão como "Desfiliado" no sistema, mas o governo continua descontando.'],
            ['semcadastro', 'Na folha sem cadastro', $c['sem_cadastro']->count(), 'warning', 'bi-person-x',
                'CPF descontado que não existe no cadastro de associados.'],
            ['valor', 'Valor diferente do esperado', $c['valor_diferente']->count(), 'warning', 'bi-cash-coin',
                'Com plano cadastrado: diferente do preço do plano.'
                . ($c['sem_plano'] > 0 && $c['valor_referencia'] !== null
                    ? " Sem plano ({$c['sem_plano']}): abaixo do valor mais comum da folha (R$ " . number_format($c['valor_referencia'], 2, ',', '.') . ').'
                    : '')],
            ['simbolico', 'Desconto simbólico (bloqueio)', $c['simbolicos']->count(), 'secondary', 'bi-slash-circle',
                'Até R$ 5,00: valor usado para impedir o desconto no Consig enquanto a exclusão não sai.'],
            ['duplo', 'Mais de um desconto', $c['mais_de_um']->count(), 'info', 'bi-files',
                'O mesmo CPF com mais de uma mensalidade (ex.: pensões).'],
            ['entraram', 'Entraram na folha', $c['entraram']->count(), 'success', 'bi-person-plus',
                $c['anterior'] ? 'Não estavam na folha de ' . $c['anterior']->competenciaDescricao() . '.' : 'Sem folha anterior confirmada para comparar.'],
            ['fora', 'Cadastrados fora da folha', $c['fora_da_folha']->count(), 'secondary', 'bi-person-lines-fill',
                'Associados não desfiliados que não aparecem nesta folha (pagam por outro meio ou deixaram de ser descontados).'],
        ];
    @endphp

    <div class="container py-4">
        <a href="{{ route('folhas.index') }}" class="btn btn-link px-0 mb-2"><i class="bi bi-arrow-left"></i> Folhas importadas</a>

        @foreach ((array) session('avisos', []) as $aviso)
            <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-1"></i>{{ $aviso }}</div>
        @endforeach
        @if ($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif

        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div>
                <h3 class="mb-0">Folha de {{ $folha->competenciaDescricao() }}</h3>
                <small class="text-muted">
                    {{ $folha->arquivo_nome }}@if ($folha->resumo_nome) + {{ $folha->resumo_nome }}@endif
                    · importada por {{ $folha->importador?->name }} em {{ $folha->created_at->format('d/m/Y H:i') }}
                </small>
            </div>
            <span class="badge fs-6 bg-{{ $folha->statusCor() }}">{{ $folha->statusDescricao() }}</span>
        </div>

        <div class="row g-3 mb-4">
            @foreach ([
                ['Associados descontados', $folha->qtd_cpfs . ' CPFs', $folha->qtd_descontos . ' descontos · ' . $c['cadastrados_na_folha'] . ' com cadastro', 'primary'],
                ['Valor bruto', $real($folha->valor_bruto), 'soma da planilha detalhada', 'info'],
                ['Retido pelo governo', $real($folha->valor_retencao), $folha->valor_retencao === null ? 'informe na confirmação'
                    : ($atraso > 0 ? 'inclui ' . $real($atraso) . ' de repasse em atraso (a receber)' : number_format((float) $folha->valor_retencao / max((float) $folha->valor_bruto, 0.01) * 100, 2, ',', '.') . '% do bruto'), 'danger'],
                ['Líquido para a ASPRA', $real($folha->valor_liquido), $folha->data_credito ? 'creditado em ' . $folha->data_credito->format('d/m/Y') . ($folha->conta ? ' · ' . $folha->conta->nome : '') : 'bruto menos retenção', 'success'],
            ] as [$titulo, $valor, $nota, $cor])
                <div class="col-6 col-lg-3">
                    <div class="card shadow-sm border-0 border-start border-4 border-{{ $cor }} h-100">
                        <div class="card-body py-2">
                            <small class="text-muted">{{ $titulo }}</small>
                            <div class="fs-5 fw-semibold">{{ $valor }}</div>
                            <small class="text-muted">{{ $nota }}</small>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        @if ($folha->emConferencia())
            <div class="card shadow-sm border-success mb-4">
                <div class="card-header bg-success text-white"><strong>Confirmar a folha</strong></div>
                <div class="card-body">
                    <p class="small mb-3">
                        Ao confirmar, o sistema registra o pagamento do mês de cada associado com cadastro
                        (quem já tiver pagamento deste mês é mantido), lança a retenção do governo como despesa,
                        o repasse em atraso (secretarias com 100% retido) como valor a receber do governo e
                        os descontos de CPFs sem cadastro numa receita à parte. Confira os pontos de atenção antes.
                    </p>
                    @if (\App\Support\InicioFinanceiro::ehHistorico($folha->competencia))
                        <div class="alert alert-info small py-2">
                            <strong>Folha de antes de {{ \App\Support\InicioFinanceiro::descricao() }}</strong> (início do financeiro no sistema):
                            o sistema registra só quem pagou. Não lança receita, retenção nem repasse no financeiro.
                        </div>
                    @endif
                    <form action="{{ route('folhas.confirmar', $folha) }}" method="POST" class="row g-2 align-items-end"
                        onsubmit="return confirm('Confirmar a folha de {{ $folha->competenciaDescricao() }} e gerar os pagamentos?')">
                        @csrf
                        <div class="col-md-3">
                            <label class="form-label small mb-1" for="data_credito">Data do crédito do governo</label>
                            <input type="date" name="data_credito" id="data_credito" class="form-control form-control-sm" required
                                value="{{ old('data_credito', now()->toDateString()) }}">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small mb-1" for="conta_id">Conta que recebeu</label>
                            <select name="conta_id" id="conta_id" class="form-select form-select-sm">
                                <option value="">Não informar</option>
                                @foreach ($contas as $conta)
                                    <option value="{{ $conta->id }}">{{ $conta->nome }} @if ($conta->banco) ({{ $conta->banco }}) @endif</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small mb-1" for="retencao">Retenção do governo (R$)</label>
                            <input type="text" name="retencao" id="retencao" class="form-control form-control-sm"
                                value="{{ old('retencao', $folha->valor_retencao !== null ? number_format((float) $folha->valor_retencao, 2, ',', '.') : '') }}"
                                placeholder="Ex.: 2.429,44">
                        </div>
                        <div class="col-md-3 d-flex gap-2">
                            <button class="btn btn-success btn-sm flex-fill"><i class="bi bi-check2-circle me-1"></i> Confirmar folha</button>
                        </div>
                    </form>
                    <form action="{{ route('folhas.destroy', $folha) }}" method="POST" class="mt-2 text-end"
                        onsubmit="return confirm('Cancelar esta importação? Nada foi lançado ainda.')">
                        @csrf @method('DELETE')
                        <button class="btn btn-link btn-sm text-danger p-0">Cancelar esta importação</button>
                    </form>
                </div>
            </div>
        @endif

        <h5 class="mb-3">Pontos de atenção</h5>
        <div class="row g-3 mb-4">
            @foreach ($pontos as [$id, $titulo, $qtd, $cor, $icone, $explica])
                <div class="col-sm-6 col-lg-3">
                    <a href="#sec-{{ $id }}" class="text-decoration-none text-reset" data-bs-toggle="collapse" role="button">
                        <div class="card h-100 shadow-sm {{ $qtd > 0 ? 'border-' . $cor : '' }}">
                            <div class="card-body py-2">
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="small fw-semibold"><i class="bi {{ $icone }} text-{{ $cor }} me-1"></i>{{ $titulo }}</span>
                                    <span class="badge bg-{{ $qtd > 0 ? $cor : 'light text-muted border' }} fs-6">{{ $qtd }}</span>
                                </div>
                                <small class="text-muted">{{ $explica }}</small>
                            </div>
                        </div>
                    </a>
                </div>
            @endforeach
        </div>

        {{-- Listas de cada ponto (abrem ao clicar no quadro) --}}
        <div class="collapse {{ $c['sairam']->isNotEmpty() ? 'show' : '' }}" id="sec-sairam">
            <div class="card shadow-sm mb-3">
                <div class="card-header text-danger"><strong>Saíram da folha</strong> <small class="text-muted">— confira se pediram desfiliação no Consig e registre na ficha</small></div>
                @include('financeiro.folhas._lista', ['linhas' => $c['sairam']->take($limite), 'total' => $c['sairam']->count(), 'comValor' => true])
            </div>
        </div>

        <div class="collapse {{ $c['desfiliados_descontados']->isNotEmpty() ? 'show' : '' }}" id="sec-desfiliados">
            <div class="card shadow-sm mb-3">
                <div class="card-header text-danger"><strong>Desfiliados ainda descontados</strong> <small class="text-muted">— pedir a exclusão no Consig ou rever a situação</small></div>
                @include('financeiro.folhas._lista', ['linhas' => $c['desfiliados_descontados']->take($limite), 'total' => $c['desfiliados_descontados']->count(), 'comValor' => true])
            </div>
        </div>

        <div class="collapse" id="sec-semcadastro">
            <div class="card shadow-sm mb-3">
                <div class="card-header"><strong>Na folha sem cadastro</strong></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Nome na folha</th><th>CPF</th><th>Matrícula</th><th>Secretaria</th><th class="text-end">Valor</th></tr></thead>
                        <tbody>
                            @forelse ($c['sem_cadastro']->take($limite) as $linha)
                                <tr>
                                    <td>{{ $linha['item']->nome }}</td>
                                    <td>{{ $mascara($linha['item']->cpf) }}</td>
                                    <td>{{ $linha['item']->matricula }}</td>
                                    <td class="small">{{ $linha['item']->secretaria }}</td>
                                    <td class="text-end">{{ $real($linha['valor']) }} @if ($linha['qtd'] > 1)<small class="text-muted">({{ $linha['qtd'] }})</small>@endif</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-muted text-center">Todos os CPFs da folha têm cadastro.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="collapse" id="sec-valor">
            <div class="card shadow-sm mb-3">
                <div class="card-header"><strong>Mensalidade diferente do esperado</strong>
                    <small class="text-muted">— preço do plano ou, sem plano cadastrado, o valor mais comum da folha</small></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Nome</th><th>CPF</th><th class="text-end">Descontado</th><th class="text-end">Esperado</th></tr></thead>
                        <tbody>
                            @forelse ($c['valor_diferente']->take($limite) as $linha)
                                <tr>
                                    <td>@if ($podeVerFicha)<a href="{{ $ficha($linha['item']->associado_id) }}">{{ $linha['item']->nome }}</a>@else{{ $linha['item']->nome }}@endif</td>
                                    <td>{{ $mascara($linha['item']->cpf) }}</td>
                                    <td class="text-end">{{ $real($linha['valor']) }}</td>
                                    <td class="text-end">
                                        {{ $real($linha['esperado']) }}
                                        <small class="text-muted d-block">{{ $linha['pelo_plano'] ? 'preço do plano' : 'mais comum (sem plano)' }}</small>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-muted text-center">Nenhuma mensalidade fora do esperado.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($c['valores']->count() > 1)
                    <div class="card-footer small text-muted">
                        Valores de mensalidade nesta folha:
                        @foreach ($c['valores'] as $valor => $qtd) {{ $real($valor) }} ({{ $qtd }})@if (!$loop->last), @endif @endforeach
                    </div>
                @endif
            </div>
        </div>

        <div class="collapse" id="sec-simbolico">
            <div class="card shadow-sm mb-3">
                <div class="card-header"><strong>Descontos simbólicos</strong> <small class="text-muted">— lembrete para acompanhar a exclusão no Consig</small></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Nome</th><th>CPF</th><th class="text-end">Valor</th></tr></thead>
                        <tbody>
                            @forelse ($c['simbolicos'] as $linha)
                                <tr>
                                    <td>@if ($linha['item']->associado_id && $podeVerFicha)<a href="{{ $ficha($linha['item']->associado_id) }}">{{ $linha['item']->nome }}</a>@else{{ $linha['item']->nome }}@endif</td>
                                    <td>{{ $mascara($linha['item']->cpf) }}</td>
                                    <td class="text-end">{{ $real($linha['valor']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-muted text-center">Nenhum.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="collapse" id="sec-duplo">
            <div class="card shadow-sm mb-3">
                <div class="card-header"><strong>Mais de uma mensalidade no mesmo CPF</strong></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Nome</th><th>CPF</th><th class="text-center">Descontos</th><th class="text-end">Total</th></tr></thead>
                        <tbody>
                            @forelse ($c['mais_de_um'] as $linha)
                                <tr>
                                    <td>@if ($linha['item']->associado_id)<a href="{{ $ficha($linha['item']->associado_id) }}">{{ $linha['item']->nome }}</a>@else{{ $linha['item']->nome }}@endif</td>
                                    <td>{{ $mascara($linha['item']->cpf) }}</td>
                                    <td class="text-center">{{ $linha['qtd'] }}</td>
                                    <td class="text-end">{{ $real($linha['valor']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-muted text-center">Nenhum.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="collapse" id="sec-entraram">
            <div class="card shadow-sm mb-3">
                <div class="card-header text-success"><strong>Entraram na folha</strong></div>
                @include('financeiro.folhas._lista', ['linhas' => $c['entraram']->take($limite), 'total' => $c['entraram']->count(), 'comValor' => true])
            </div>
        </div>

        <div class="collapse" id="sec-fora">
            <div class="card shadow-sm mb-3">
                <div class="card-header"><strong>Cadastrados fora da folha</strong> <small class="text-muted">— primeiros {{ $limite }}</small></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Associado</th><th>CPF</th></tr></thead>
                        <tbody>
                            @forelse ($c['fora_da_folha']->take($limite) as $a)
                                <tr><td><a href="{{ $ficha($a->id) }}">{{ $a->nome }}</a></td><td>{{ $mascara($a->cpf) }}</td></tr>
                            @empty
                                <tr><td colspan="2" class="text-muted text-center">Todos os associados cadastrados estão na folha.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="row g-4 mt-1">
            <div class="col-lg-8">
                <div class="card shadow-sm">
                    <div class="card-header"><strong>Por secretaria</strong></div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light"><tr><th>Secretaria</th><th class="text-end">Total</th><th class="text-end">Retenção</th><th class="text-end">Líquido</th></tr></thead>
                            <tbody>
                                @forelse ($c['por_secretaria'] as $s)
                                    <tr>
                                        <td class="small">{{ $s->secretaria }}</td>
                                        <td class="text-end text-nowrap">{{ $real($s->total) }}</td>
                                        <td class="text-end text-danger text-nowrap">
                                            {{ $real($s->retencao) }}
                                            @if ((float) $s->total > 0 && (float) $s->retencao >= (float) $s->total)
                                                <span class="badge bg-warning text-dark" title="O governo reteve o valor inteiro: repasse em atraso, fica a receber">repasse em atraso</span>
                                            @endif
                                        </td>
                                        <td class="text-end text-nowrap">{{ $real($s->liquido) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-muted text-center">O resumo por secretaria não foi enviado.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card shadow-sm">
                    <div class="card-header"><strong>Por tipo de desconto</strong></div>
                    <ul class="list-group list-group-flush">
                        @foreach ($c['por_especie'] as $especie => $dados)
                            <li class="list-group-item d-flex justify-content-between">
                                <span>{{ ucfirst(mb_strtolower($especie)) }} <small class="text-muted">({{ $dados['qtd'] }})</small></span>
                                <strong>{{ $real($dados['valor']) }}</strong>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </div>
@endsection
