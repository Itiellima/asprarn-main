<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Relatório – {{ $t->titulo }}</title>
    <style>
        body { font-family: Arial, sans-serif; color: #222; margin: 24px; font-size: 12px; }
        .topo { border-bottom: 3px solid #0a499c; padding-bottom: 8px; margin-bottom: 12px; display: flex; align-items: center; gap: 14px; }
        .topo img { height: 60px; }
        h1 { font-size: 18px; margin: 0; color: #0a499c; } h2 { font-size: 14px; color: #0a499c; margin: 18px 0 6px; }
        table { width: 100%; border-collapse: collapse; } th, td { border: 1px solid #ccc; padding: 4px 6px; text-align: left; } th { background: #e8eef8; }
        .codigo { font-family: monospace; } .rodape { margin-top: 18px; border-top: 1px solid #ccc; padding-top: 8px; font-size: 11px; }
        .caixa { border: 2px solid #0a499c; padding: 8px; margin-top: 12px; }
        @media print { .nao-imprimir { display: none; } body { margin: 10mm; } }
    </style>
</head>
<body>
    <div class="nao-imprimir" style="text-align:right;margin-bottom:8px"><button onclick="window.print()">Imprimir / salvar em PDF</button></div>
    <div class="topo">
        <img src="{{ asset('img/Aspra.png') }}" alt="" onerror="this.style.display='none'">
        <div><h1>Relatório de presença e votações</h1>
            <div>ASPRA PM/RN – {{ \App\Models\Video\Transmissao::TIPOS[$t->tipo] }}: <b>{{ $t->titulo }}</b></div>
            <div>Data: {{ $t->inicio_previsto->format('d/m/Y \à\s H:i') }} · Transmissão por vídeo</div></div>
    </div>
    @if ($t->descricao)<div><b>Pauta:</b> {{ $t->descricao }}</div>@endif

    <h2>Lista de presença ({{ $presentes->count() }})</h2>
    <p style="margin:0 0 6px">Cada participante foi avisado, antes de entrar, de que a presença seria registrada pelo sistema, e confirmou que estava ciente.</p>
    <table>
        <thead><tr><th>#</th><th>Nome</th><th>Matrícula</th><th>Entrou</th><th>Última vez</th><th>Tempo</th><th>Código</th></tr></thead>
        <tbody>
        @forelse ($presentes as $i => $p)
            <tr><td>{{ $i + 1 }}</td><td>{{ $p->associado?->nome ?? $p->user?->name }}</td><td>{{ $p->associado?->matricula }}</td>
                <td>{{ $p->entrou_em->format('d/m/Y H:i') }}</td><td>{{ $p->visto_em->format('H:i') }}</td><td>{{ $p->minutos }} min</td><td class="codigo">{{ $p->codigo }}</td></tr>
        @empty
            <tr><td colspan="7">Nenhuma presença registrada.</td></tr>
        @endforelse
        </tbody>
    </table>

    @foreach ($t->votacoes as $n => $v)
        <h2>Votação {{ $n + 1 }}: {{ $v->pergunta }}</h2>
        <div>{{ \App\Models\Video\Votacao::MODOS[$v->modo] }} · aberta {{ $v->aberta_em?->format('H:i') ?? '—' }} · encerrada {{ $v->encerrada_em?->format('H:i') ?? ($v->status === 'aberta' ? 'ainda aberta' : '—') }} · {{ $v->votos->count() }} voto(s)</div>
        @if ($v->resultadoVisivel())
        <table style="margin-top:4px;width:auto">
            <thead><tr><th>Opção</th><th>Votos</th></tr></thead>
            <tbody>@foreach ($v->resultado() as $op => $q)<tr><td>{{ $op }}</td><td>{{ $q }}</td></tr>@endforeach</tbody>
        </table>
        @else
        <div style="margin-top:4px">Votação secreta: o resultado aparece depois de encerrada.</div>
        @endif
        <table style="margin-top:6px">
            <thead><tr><th>Nome</th><th>Matrícula</th>@if ($v->modo === 'nominal')<th>Voto</th>@endif<th>Hora</th><th>Código</th></tr></thead>
            <tbody>
            @forelse ($v->votos->sortBy('votado_em') as $vt)
                <tr><td>{{ $vt->associado?->nome ?? $vt->user?->name }}</td><td>{{ $vt->associado?->matricula }}</td>@if ($v->modo === 'nominal')<td>{{ $vt->opcao }}</td>@endif
                    <td>{{ $vt->votado_em->format('H:i') }}</td><td class="codigo">{{ $vt->codigo }}</td></tr>
            @empty
                <tr><td colspan="5">Nenhum voto.</td></tr>
            @endforelse
            </tbody>
        </table>
        @if ($v->modo === 'secreto')<div style="font-size:11px">Votação secreta: a lista mostra quem votou; as escolhas ficam só na contagem, sem identificação.</div>@endif
    @endforeach

    <div class="caixa">
        <b>Código de conferência deste relatório: <span class="codigo">{{ $t->codigo_relatorio }}</span></b><br>
        Confira este relatório, uma presença ou um voto em <b>{{ route('transmissao.conferir') }}</b>, digitando o código.
    </div>
    <div class="rodape">Emitido pelo sistema da ASPRA PM/RN em {{ $t->relatorio_em?->format('d/m/Y \à\s H:i') }}{{ $emissor ? ' por ' . $emissor->name : '' }}. Impresso em {{ now()->format('d/m/Y H:i') }}.</div>
</body>
</html>
