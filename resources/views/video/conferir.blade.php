@extends('layouts.main')

@section('title', 'ASPRA-RN - Conferir presença ou voto')

@section('content')
    <div class="container py-5" style="max-width: 640px">
        <h3 class="mb-1"><i class="bi bi-patch-check"></i> Conferir presença, voto ou relatório</h3>
        <p class="text-muted small">Assembleias e reuniões por vídeo da ASPRA PM/RN. Digite o código que aparece no comprovante ou no relatório.</p>
        <form method="GET" class="d-flex gap-2 mb-4">
            <input name="codigo" value="{{ $codigo }}" class="form-control text-uppercase font-monospace" placeholder="Ex.: ABCD-2345" maxlength="12" required>
            <button class="btn btn-primary">Conferir</button>
        </form>
        @if ($achado)
            @switch($achado['tipo'])
                @case('presenca')
                    @php $p = $achado['p']; @endphp
                    <div class="alert alert-success"><b><i class="bi bi-check-circle"></i> Presença confirmada</b><br>
                        {{ \App\Services\Video\AssembleiaService::nomeParcial($p->associado?->nome ?? $p->user?->name) }} esteve em
                        <b>{{ $p->transmissao->titulo }}</b> ({{ $p->transmissao->inicio_previsto->format('d/m/Y') }}).<br>
                        Entrou às {{ $p->entrou_em->format('H:i') }} · tempo de participação: {{ $p->minutos }} min.</div>
                    @break
                @case('voto')
                    @php $v = $achado['v']; @endphp
                    <div class="alert alert-success"><b><i class="bi bi-check-circle"></i> Voto registrado</b><br>
                        {{ \App\Services\Video\AssembleiaService::nomeParcial($v->associado?->nome ?? $v->user?->name) }} votou em
                        "<b>{{ $v->votacao->pergunta }}</b>" ({{ $v->votacao->transmissao->titulo }}) às {{ $v->votado_em->format('d/m/Y H:i') }}.<br>
                        @if ($v->votacao->modo === 'nominal') Voto: <b>{{ $v->opcao }}</b>. @else Votação secreta: o voto não é mostrado. @endif</div>
                    @break
                @case('relatorio')
                    @php $t = $achado['t']; @endphp
                    <div class="alert alert-success"><b><i class="bi bi-check-circle"></i> Relatório autêntico</b><br>
                        {{ \App\Models\Video\Transmissao::TIPOS[$t->tipo] }} <b>{{ $t->titulo }}</b> ({{ $t->inicio_previsto->format('d/m/Y') }}).<br>
                        Emitido em {{ $t->relatorio_em?->format('d/m/Y H:i') }} · {{ $t->presencas_count }} presença(s) registrada(s).</div>
                    @break
                @case('r_presenca')
                    @php $p = $achado['p']; $r = $p->reuniao; @endphp
                    <div class="alert alert-success"><b><i class="bi bi-check-circle"></i> Presença confirmada</b><br>
                        {{ \App\Services\Video\AssembleiaService::nomeParcial($p->nomeExibido()) }} participou da reunião por vídeo
                        <b>{{ $r->sigilosa() ? 'do setor Jurídico (sigilosa)' : $r->titulo }}</b> ({{ ($r->aberta_em ?? $r->inicio_previsto)?->format('d/m/Y') }}).<br>
                        Entrou às {{ $p->entrou_em?->format('H:i') }} · tempo de participação: {{ $p->minutos() }} min.</div>
                    @break
                @case('r_voto')
                    @php $v = $achado['v']; $r = $v->votacao->reuniao; @endphp
                    <div class="alert alert-success"><b><i class="bi bi-check-circle"></i> Voto registrado</b><br>
                        {{ \App\Services\Video\AssembleiaService::nomeParcial($v->participante?->nomeExibido()) }} votou na reunião por vídeo
                        <b>{{ $r->sigilosa() ? 'do setor Jurídico (sigilosa)' : $r->titulo }}</b> às {{ $v->votado_em->format('d/m/Y H:i') }}.<br>
                        @if ($r->sigilosa()) O conteúdo da votação é sigiloso. @elseif ($v->votacao->modo === 'nominal') Pergunta: "{{ $v->votacao->pergunta }}" · voto: <b>{{ $v->opcao }}</b>. @else "{{ $v->votacao->pergunta }}" · votação secreta: o voto não é mostrado. @endif</div>
                    @break
                @case('r_relatorio')
                    @php $r = $achado['r']; @endphp
                    <div class="alert alert-success"><b><i class="bi bi-check-circle"></i> Relatório autêntico</b><br>
                        Reunião por vídeo <b>{{ $r->sigilosa() ? 'do setor Jurídico (sigilosa)' : $r->titulo }}</b> ({{ ($r->aberta_em ?? $r->inicio_previsto)?->format('d/m/Y') }}).<br>
                        Emitido em {{ $r->relatorio_em?->format('d/m/Y H:i') }} · {{ $r->participantes_count }} participante(s).</div>
                    @break
                @default
                    <div class="alert alert-danger"><i class="bi bi-x-circle"></i> Código não encontrado. Confira se digitou certo.</div>
            @endswitch
        @endif
    </div>
@endsection
