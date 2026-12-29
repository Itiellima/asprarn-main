<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Relatório – {{ $reuniao->titulo }}</title>
    <style>
        body { font-family: Arial, sans-serif; color: #222; margin: 24px; font-size: 12px; }
        .topo { border-bottom: 3px solid #0a499c; padding-bottom: 8px; margin-bottom: 12px; display: flex; align-items: center; gap: 14px; }
        .topo img { height: 60px; }
        h1 { font-size: 18px; margin: 0; color: #0a499c; } h2 { font-size: 14px; color: #0a499c; margin: 18px 0 6px; }
        table { width: 100%; border-collapse: collapse; } th, td { border: 1px solid #ccc; padding: 4px 6px; text-align: left; vertical-align: top; } th { background: #e8eef8; }
        .codigo { font-family: monospace; } .rodape { margin-top: 18px; border-top: 1px solid #ccc; padding-top: 8px; font-size: 11px; }
        .caixa { border: 2px solid #0a499c; padding: 8px; margin-top: 12px; } .sigilo { border: 2px solid #b02a37; color: #b02a37; padding: 4px 8px; display: inline-block; margin-bottom: 8px; font-weight: bold; }
        .ata { white-space: pre-wrap; border: 1px solid #ccc; padding: 8px; }
        @media print { .nao-imprimir { display: none; } body { margin: 10mm; } }
    </style>
</head>
<body>
    @php $presentes = $reuniao->participantes->where('status', 'admitido')->sortBy('entrou_em')->values(); @endphp
    <div class="nao-imprimir" style="text-align:right;margin-bottom:8px"><button onclick="window.print()">Imprimir / salvar em PDF</button></div>
    @if ($reuniao->sigilosa())<div class="sigilo">SIGILOSO – Jurídico{{ $reuniao->caso ? ' · Caso ' . $reuniao->caso->numero : '' }}</div>@endif
    <div class="topo">
        <img src="{{ asset('img/Aspra.png') }}" alt="" onerror="this.style.display='none'">
        <div><h1>Relatório da reunião por vídeo</h1>
            <div>ASPRA PM/RN – {{ \App\Models\Reuniao\Reuniao::TIPOS[$reuniao->tipo] }}: <b>{{ $reuniao->titulo }}</b></div>
            <div>{{ $reuniao->unidade ? $reuniao->unidade->rotulo() . ' · ' : '' }}Aberta em {{ $reuniao->aberta_em?->format('d/m/Y \à\s H:i') ?? '—' }} · encerrada em {{ $reuniao->encerrada_em?->format('d/m/Y \à\s H:i') ?? '—' }}</div>
            <div>Organizada por {{ $reuniao->criador?->name }}</div></div>
    </div>
    @if ($reuniao->pauta)<div><b>Pauta:</b> {{ $reuniao->pauta }}</div>@endif

    <h2>Lista de presença ({{ $presentes->count() }})</h2>
    <p style="margin:0 0 6px">Antes de entrar, cada participante foi avisado de que a presença seria registrada pelo sistema e confirmou que estava ciente. Os convidados de fora informaram nome, CPF e código individual de convite e foram aceitos por quem organizava.</p>
    <table>
        <thead><tr><th>#</th><th>Nome</th><th>CPF</th><th>Vínculo</th><th>Entrou</th><th>Saiu</th><th>Tempo</th><th>Código</th></tr></thead>
        <tbody>
        @forelse ($presentes as $i => $p)
            <tr><td>{{ $i + 1 }}</td><td>{{ $p->nomeExibido() }}@if ($p->papel === 'organizador') (organizador)@endif</td><td class="codigo">{{ $p->cpfFormatado() ?? '—' }}</td><td>{{ $p->vinculo() }}</td>
                <td>{{ $p->entrou_em?->format('d/m/Y H:i') }}</td><td>{{ $p->saiu_em?->format('H:i') }}</td><td>{{ $p->minutos() }} min</td><td class="codigo">{{ $p->codigo_presenca }}</td></tr>
        @empty
            <tr><td colspan="8">Nenhuma presença registrada.</td></tr>
        @endforelse
        </tbody>
    </table>

    @if ($reuniao->votacoes->isNotEmpty())
        <h2>Votações</h2>
        @foreach ($reuniao->votacoes as $v)
            <p style="margin:8px 0 4px"><b>{{ $v->pergunta }}</b> – {{ $v->modo === 'secreto' ? 'votação secreta' : 'votação nominal' }}, aberta às {{ $v->aberta_em?->format('H:i') }}, encerrada às {{ $v->encerrada_em?->format('H:i') }}.
                Resultado: @foreach ($v->resultado() as $o => $n){{ $o }}: <b>{{ $n }}</b>{{ !$loop->last ? '; ' : '.' }}@endforeach</p>
            <table>
                <thead><tr><th>Participante</th><th>CPF</th>@if ($v->modo === 'nominal')<th>Voto</th>@endif<th>Horário</th><th>Código do voto</th></tr></thead>
                <tbody>
                @foreach ($v->votos->sortBy('votado_em') as $vt)
                    <tr><td>{{ $vt->participante?->nomeExibido() }}</td><td class="codigo">{{ $vt->participante?->cpfFormatado() }}</td>@if ($v->modo === 'nominal')<td>{{ $vt->opcao }}</td>@endif<td>{{ $vt->votado_em->format('H:i:s') }}</td><td class="codigo">{{ $vt->codigo }}</td></tr>
                @endforeach
                </tbody>
            </table>
        @endforeach
    @endif

    <h2>Ata / resumo</h2>
    <div class="ata">{{ $reuniao->ata ?: 'Sem ata registrada.' }}</div>
    @if ($reuniao->gravacoesSalvas())<p>A reunião foi gravada com a concordância de todos os presentes. {{ $reuniao->temGravacaoGuardada() ? 'A gravação está guardada no sistema da ASPRA.' : 'A gravação foi excluída depois, com registro na auditoria.' }}</p>@endif

    <div class="caixa">Código de conferência deste relatório: <b class="codigo" style="font-size:14px">{{ $reuniao->codigo_relatorio }}</b><br>
        Emitido em {{ $reuniao->relatorio_em?->format('d/m/Y \à\s H:i') }} por {{ $emissor?->name }}. Confira a autenticidade, a presença e os votos em {{ route('transmissao.conferir') }}.</div>
    <div class="rodape">Documento gerado pelo sistema da ASPRA PM/RN. @if ($reuniao->sigilosa()) Conteúdo sigiloso do setor Jurídico: não divulgar. @endif</div>
</body>
</html>
