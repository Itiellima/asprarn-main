<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8"><meta name="robots" content="noindex, nofollow">
    <title>@yield('title')</title>
    <style>
        @page { size: A4; margin: 18mm 16mm; }
        body { font-family: "Times New Roman", Times, serif; color: #000; max-width: 800px; margin: 0 auto; padding: 16px; }
        .cab { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        .cab img.aspra { height: 70px; } .cab img.tjrn { height: 84px; }
        .cab .txt { text-align: center; font-weight: bold; font-size: 15px; line-height: 1.35; }
        .sist { text-align: center; margin: 18px 0 8px; font-weight: bold; line-height: 1.35; }
        h2 { text-align: center; font-size: 19px; margin: 22px 0 6px; font-weight: normal; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th, td { border: 1px solid #000; padding: 4px 6px; font-size: 14px; vertical-align: top; }
        th { font-size: 15px; }
        td.n { text-align: right; width: 120px; }
        .total { text-align: right; font-weight: bold; margin-top: 4px; }
        .comissao { text-align: center; margin-top: 60px; line-height: 2.1; }
        .local { text-align: right; font-style: italic; margin-top: 50px; }
        .nota { font-size: 12px; margin-top: 8px; }
        .imprimir { position: fixed; top: 10px; right: 10px; font-family: sans-serif; }
        @media print { .imprimir { display: none; } }
    </style>
</head>
<body>
    <div class="imprimir"><button onclick="print()">Imprimir / salvar em PDF</button></div>
    {{-- Duas logos, como no resultado de 2018 (sistema cedido pelo TJRN): decisão do presidente em 22/12/2026 --}}
    <div class="cab">
        <img class="aspra" src="/img/Aspra.png" alt="ASPRA PM/RN">
        <div class="txt">TJRN - Tribunal de Justiça do Estado do Rio Grande do Norte<br><br>ASPRA PM/RN – Associação dos Praças da Polícia<br>Militar do Estado do Rio Grande do Norte</div>
        <img class="tjrn" src="/img/brasao-tjrn.png" alt="TJRN">
    </div>
    <div class="sist">Votação ASPRA<br>{{ $p->tipo === 'deliberacao' ? 'Deliberação' : ($p->tipo === 'consulta' ? 'Consulta aos associados' : 'Comissão Eleitoral') }}</div>
    <div><strong>{{ $p->porPergunta() ? 'Votação' : 'Pleito' }}:</strong> {{ $p->titulo }}</div>
    @yield('content')
    @if ($p->comissao)
        <div class="comissao"><strong>{{ $p->tipo === 'deliberacao' ? 'Mesa' : 'Comissão Eleitoral' }}</strong><br>@foreach ($p->comissao as $nome){{ $nome }}<br>@endforeach</div>
    @endif
    <div class="local">{{ $p->local }}, {{ \Illuminate\Support\Carbon::parse($dataDoc ?? now())->locale('pt_BR')->translatedFormat('d \d\e F \d\e Y') }}</div>
</body>
</html>
