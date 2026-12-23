@extends('layouts.main')
@section('title', ($p ? 'Editar' : 'Nova') . ' votação – ASPRA PM/RN')
@php
    use App\Models\Votacao\Pleito;
    $porPergunta = in_array($tipo, ['deliberacao', 'consulta'], true);
    $exigeQuite = old('exige_quite', $p?->exige_quite ?? true);
@endphp
@section('content')
@include('votacao.gestao._nav')
<div class="container" style="max-width:860px">
    <h4>{{ $p ? 'Editar votação' : 'Nova votação' }} <small class="text-muted fs-6">· {{ Pleito::TIPOS[$tipo] }}</small></h4>
    @if ($tipo === 'regional')<div class="alert alert-light border small">Estatuto, art. 73, § 2º: a eleição dos Representantes das Regionais ocorre 30 dias depois do término da eleição geral. Cada associado vota só nas chapas da sua regional (a do cadastro).</div>@endif
    @if ($tipo === 'eleicao')<div class="alert alert-light border small">Estatuto: Presidente Executivo, Vice-Presidente Executivo e membros do Conselho Fiscal, em cédula única por chapa (arts. 75 e 76). Votam os associados efetivos quites. Não há voto por procuração.</div>@endif
    <form method="POST" action="{{ $p ? route('votacao.gestao.update', $p) : route('votacao.gestao.store') }}" class="card"><div class="card-body">
        @csrf @if ($p) @method('PUT') @endif
        <input type="hidden" name="tipo" value="{{ $tipo }}">
        <div class="row g-3">
            <div class="col-12"><label class="form-label">Título</label>
                <input name="titulo" value="{{ old('titulo', $p?->titulo) }}" class="form-control" required maxlength="250" placeholder="{{ ['eleicao' => 'Eleições ASPRA PM/RN 2027/2030', 'regional' => 'Eleição dos Representantes das Regionais 2027', 'deliberacao' => 'Reunião da Diretoria – aprovação do orçamento 2027', 'consulta' => 'Consulta: proposta de acordo com o Governo do Estado'][$tipo] }}"></div>
            @if ($porPergunta && !$p)
                <div class="col-12"><label class="form-label">Pergunta</label><input name="pergunta" value="{{ old('pergunta') }}" class="form-control" required maxlength="500" placeholder="Ex.: Você aprova a proposta de acordo apresentada pelo Governo?"></div>
            @endif
            <div class="col-12"><label class="form-label">Texto de apresentação (aparece para o eleitor)</label><textarea name="descricao" rows="3" class="form-control">{{ old('descricao', $p?->descricao) }}</textarea></div>
            @if ($tipo === 'deliberacao')
                <div class="col-md-6"><label class="form-label">Diretoria ou conselho que delibera</label>
                    <select name="diretoria_id" class="form-select" required>
                        <option value="">Escolha…</option>
                        @foreach ($diretorias as $d)<option value="{{ $d->id }}" @selected(old('diretoria_id', $p?->diretoria_id) == $d->id)>{{ $d->nome }} ({{ $d->membros_ativos }} membros ativos)</option>@endforeach
                    </select>
                    <div class="form-text">Os membros são cadastrados no menu Diretorias.</div></div>
            @endif
            <div class="col-md-4"><label class="form-label">Abertura</label><input type="datetime-local" name="inicio" value="{{ old('inicio', $p?->inicio?->format('Y-m-d\TH:i')) }}" class="form-control" required></div>
            <div class="col-md-4"><label class="form-label">Encerramento</label><input type="datetime-local" name="fim" value="{{ old('fim', $p?->fim?->format('Y-m-d\TH:i')) }}" class="form-control" required></div>
            <div class="col-md-4"><label class="form-label">Local (sai no resultado)</label><input name="local" value="{{ old('local', $p?->local ?? 'Natal') }}" class="form-control" maxlength="100"></div>
            <div class="col-12">
                <div class="form-check form-check-inline"><input type="hidden" name="permite_branco" value="0"><input type="checkbox" name="permite_branco" value="1" class="form-check-input" id="pb" @checked(old('permite_branco', $p?->permite_branco ?? true))><label for="pb" class="form-check-label">{{ $porPergunta ? 'Permite abstenção' : 'Permite voto em branco' }}</label></div>
                @unless ($porPergunta)<div class="form-check form-check-inline"><input type="hidden" name="permite_nulo" value="0"><input type="checkbox" name="permite_nulo" value="1" class="form-check-input" id="pn" @checked(old('permite_nulo', $p?->permite_nulo ?? true))><label for="pn" class="form-check-label">Permite voto nulo</label></div>@endunless
                @if ($tipo === 'deliberacao')<div class="form-check form-check-inline"><input type="hidden" name="voto_aberto" value="0"><input type="checkbox" name="voto_aberto" value="1" class="form-check-input" id="va" @checked(old('voto_aberto', $p?->voto_aberto))><label for="va" class="form-check-label">Voto aberto (o voto de cada membro sai no resultado, para a ata)</label></div>@endif
            </div>
            @if ($tipo !== 'deliberacao')
                <div class="col-12"><div class="border rounded p-3 bg-light">
                    <div class="form-check mb-2"><input type="hidden" name="exige_quite" value="0"><input type="checkbox" name="exige_quite" value="1" class="form-check-input" id="eq" @checked($exigeQuite)><label for="eq" class="form-check-label fw-semibold">Só associados quites votam</label></div>
                    <div class="row g-2">
                        <div class="col-md-5"><label class="form-label small">Mensalidades pagas até o mês</label><input type="month" name="quite_referencia" value="{{ old('quite_referencia', $p?->quite_referencia?->format('Y-m')) }}" class="form-control"></div>
                        <div class="col-md-4"><label class="form-label small">Quantos meses seguidos</label><input type="number" name="quite_meses" min="1" max="24" value="{{ old('quite_meses', $p?->quite_meses ?? 3) }}" class="form-control"></div>
                    </div>
                    <div class="form-text">Quite = tem a mensalidade paga (em Pagamentos) em cada um desses meses. Use o último mês com a folha de consignação já importada. Quem ficar de fora por exceção (ex.: filiado há menos meses) pode ser incluído pela Comissão, com motivo.</div>
                </div></div>
            @endif
            <div class="col-12"><label class="form-label">{{ $tipo === 'deliberacao' ? 'Mesa' : 'Comissão Eleitoral' }} (um nome por linha, como sai no resultado)</label>
                <textarea name="comissao_texto" rows="4" class="form-control" placeholder="Fulano de Tal, Sgt PM">{{ old('comissao_texto', implode("\n", $p?->comissao ?? [])) }}</textarea></div>
        </div>
    </div>
    <div class="card-footer text-end"><a href="{{ $p ? route('votacao.gestao.show', $p) : route('votacao.gestao.index') }}" class="btn btn-link">Voltar</a><button class="btn btn-primary">Salvar</button></div>
    </form>
</div>
@endsection
