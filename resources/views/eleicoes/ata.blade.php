{{--
    Ata da eleição para imprimir ou "Salvar como PDF" pelo navegador (sem biblioteca de PDF).
    Mesmo cabeçalho dos documentos em resources/views/associado/pdf.
    Não contém voto individual: só totais, lista de quem votou (sem o voto) e o registro de ações.
--}}
@php
    $resultado = $eleicao->resultado;
    $pct = fn ($n, $total) => $total ? number_format($n * 100 / $total, 1, ',', '.') : '0,0';
@endphp
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ata - {{ $eleicao->titulo }} - ASPRA</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-LN+7fdVzj6u52u30Kp6M/trliBMCMKTyK833zpbD+pXdCLuTusPj697FH4R/5mcr" crossorigin="anonymous">
    <style>
        body { background: #e9ecef; }
        .pagina {
            max-width: 21cm;
            padding: 2cm;
            margin: 1cm auto;
            border: 1px solid #ccc;
            background: #fff;
            font-family: 'Times New Roman', Arial, sans-serif;
            font-size: 12pt;
        }
        .cabecalho { text-align: center; margin-bottom: 24px; position: relative; min-height: 100px; }
        .cabecalho img { position: absolute; left: -15px; top: 0; width: 110px; height: 100px; }
        .cabecalho .titulo { font-size: 13pt; font-weight: bold; line-height: 1.4; }
        h1 { font-size: 14pt; text-align: center; text-decoration: underline; font-weight: bold; margin: 16px 0; }
        h2 { font-size: 12pt; font-weight: bold; margin-top: 20px; }
        table { font-size: 11pt; }
        .hash { font-family: monospace; word-break: break-all; font-size: 10pt; }
        .assinaturas { display: flex; gap: 40px; margin-top: 60px; }
        .assinaturas div { flex: 1; text-align: center; border-top: 1px solid #000; padding-top: 4px; font-size: 11pt; }
        .barra-acoes { max-width: 21cm; margin: 1cm auto 0; display: flex; justify-content: flex-end; gap: 10px; }
        @media print {
            @page { size: A4; margin: 1.5cm; }
            body { background: #fff; }
            .barra-acoes { display: none !important; }
            .pagina { border: none; margin: 0; padding: 0; max-width: none; }
        }
        @media (max-width: 600px) {
            .pagina { padding: 1rem; margin: 0; }
            .cabecalho img { position: static; display: block; margin: 0 auto 8px; }
        }
    </style>
</head>

<body>
    <div class="barra-acoes px-3">
        <button type="button" class="btn btn-primary" onclick="window.print()">Imprimir / salvar PDF</button>
    </div>

    <div class="pagina">
        <div class="cabecalho">
            <img src="/img/aspra-logo-noname.png" alt="Logo">
            <div class="titulo">
                ASSOCIAÇÃO DOS PRAÇAS DA POLÍCIA MILITAR <br>
                DO ESTADO DO RIO GRANDE DO NORTE <br>
                (ASPRA PM/RN)
            </div>
        </div>

        <h1>
            @if ($eleicao->cancelada() && !$eleicao->anulada()) ATA DE CANCELAMENTO DA @else ATA DA @endif
            {{ mb_strtoupper($eleicao->titulo) }}
        </h1>

        @if ($eleicao->cancelada())
            <div class="alert alert-danger">
                <strong>ELEIÇÃO {{ $eleicao->anulada() ? 'ANULADA' : 'CANCELADA' }}</strong>
                em {{ $eleicao->cancelada_em->format('d/m/Y \à\s H:i:s') }}
                @if ($eleicao->canceladaPor) por {{ $eleicao->canceladaPor->name }}@endif.
                <br><strong>Motivo:</strong> {{ $eleicao->motivo_cancelamento }}
                @if ($eleicao->anulada())
                    <br>O resultado abaixo foi apurado, mas <strong>não tem validade</strong>.
                @else
                    <br>A eleição foi cancelada antes da apuração: os votos <strong>não foram contados</strong>.
                @endif
            </div>
        @endif

        @unless ($integra)
            <div class="alert alert-danger">
                <strong>Atenção:</strong> a urna não bate com o resultado apurado. Esta ata não deve ser usada até a comissão eleitoral verificar.
            </div>
        @endunless

        <table class="table table-sm table-bordered">
            <tr><th style="width: 40%">Cargo</th><td>{{ $eleicao->cargo }}</td></tr>
            <tr><th>Período de votação</th><td>{{ $eleicao->inicio->format('d/m/Y H:i') }} a {{ $eleicao->fim->format('d/m/Y H:i') }}</td></tr>
            <tr><th>Abertura (lista congelada)</th><td>{{ $eleicao->aberta_em?->format('d/m/Y H:i:s') }}</td></tr>
            <tr><th>Apuração</th><td>{{ $eleicao->apurada_em?->format('d/m/Y H:i:s') ?? 'Não realizada' }}</td></tr>
            <tr><th>Situações com direito a voto</th><td>{{ $eleicao->situacoes->pluck('nome')->implode(', ') }}</td></tr>
            <tr><th>Modalidade</th><td>Voto eletrônico secreto pelo sistema da associação</td></tr>
        </table>

        @if ($eleicao->temResultado())
        <h2>Totais</h2>
        <table class="table table-sm table-bordered">
            <tr><th style="width: 40%">Eleitores aptos</th><td>{{ $resultado['eleitores'] }}</td></tr>
            <tr><th>Votantes</th><td>{{ $resultado['votantes'] }} ({{ $pct($resultado['votantes'], $resultado['eleitores']) }}%)</td></tr>
            <tr><th>Abstenções</th><td>{{ $resultado['abstencoes'] }}</td></tr>
            <tr><th>Votos na urna</th><td>{{ $resultado['votos'] }} (confere com o número de votantes)</td></tr>
        </table>

        <h2>Votos por candidato</h2>
        <table class="table table-sm table-bordered">
            <thead>
                <tr><th>Candidato</th><th class="text-end">Votos</th><th class="text-end">% dos votantes</th></tr>
            </thead>
            <tbody>
                @foreach ($resultado['candidatos'] as $candidato)
                    <tr>
                        <td>{{ $candidato['nome'] }}</td>
                        <td class="text-end">{{ $candidato['votos'] }}</td>
                        <td class="text-end">{{ $pct($candidato['votos'], $resultado['votantes']) }}%</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <h2>Código de verificação</h2>
        <p class="mb-1">SHA-256 dos dados desta ata, gerado na apuração. Qualquer alteração no resultado muda este código.</p>
        <p class="hash">{{ $eleicao->hash_apuracao }}</p>
        @else
        <h2>Participação até o cancelamento</h2>
        <table class="table table-sm table-bordered">
            <tr><th style="width: 40%">Eleitores aptos</th><td>{{ $totalEleitores }}</td></tr>
            <tr><th>Votantes</th><td>{{ $votantes->count() }} ({{ $pct($votantes->count(), $totalEleitores) }}%)</td></tr>
            <tr><th>Votos por candidato</th><td>Não contados (eleição cancelada antes da apuração)</td></tr>
        </table>
        @endif

        <h2>Registro de ações</h2>
        <table class="table table-sm table-bordered">
            <thead><tr><th>Data</th><th>Usuário</th><th>Ação</th><th>Detalhes</th></tr></thead>
            <tbody>
                @foreach ($eleicao->registros as $registro)
                    <tr>
                        <td class="text-nowrap">{{ $registro->created_at->format('d/m/Y H:i:s') }}</td>
                        <td>{{ $registro->usuario->name ?? '—' }}</td>
                        <td>{{ $registro->acaoDescricao() }}</td>
                        <td class="text-break">{{ $registro->detalhes }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <h2>Lista de votantes ({{ $votantes->count() }})</h2>
        <p class="small mb-1">Em ordem alfabética. A lista indica apenas quem votou; o voto é secreto e não fica ligado ao eleitor.</p>
        <ol class="small" style="columns: 2">
            @foreach ($votantes as $votante)
                <li>{{ $votante->nome }}</li>
            @endforeach
        </ol>

        <div class="assinaturas">
            <div>Presidente da comissão eleitoral</div>
            <div>Membro da comissão eleitoral</div>
        </div>
    </div>
</body>

</html>
