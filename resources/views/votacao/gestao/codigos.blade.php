<!DOCTYPE html>
<html lang="pt-br"><head><meta charset="UTF-8"><meta name="robots" content="noindex, nofollow"><title>Códigos de acesso – {{ $p->titulo }}</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet">
<style>@media print { .nao-imprimir { display: none !important; } .bilhete { break-inside: avoid; } } .bilhete { border: 1px dashed #999; padding: 10px; }</style></head>
<body class="p-3">
<div class="nao-imprimir alert alert-warning">
    <strong>Atenção:</strong> os códigos aparecem só nesta página. Imprima os bilhetes ou baixe a planilha agora; ao fechar, não dá para ver de novo
    (só gerar outro código, que cancela o anterior). Entregue cada código só ao próprio associado.
    <div class="mt-2 d-flex gap-2"><button class="btn btn-sm btn-dark" onclick="print()">Imprimir bilhetes</button><button class="btn btn-sm btn-outline-dark" id="csv">Baixar planilha (CSV)</button></div>
</div>
<h5 class="nao-imprimir">{{ $p->titulo }} – {{ $lista->count() }} código(s)</h5>
<div class="row g-2">
    @foreach ($lista as $item)
        @php $e = $item['eleitor']; $a = $e->associado; $cel = preg_replace('/\D/', '', (string) $a->contato?->tel_celular); @endphp
        <div class="col-md-6"><div class="bilhete small">
            <div class="fw-bold">Votação ASPRA – {{ $p->titulo }}</div>
            <div>{{ $a->nome }} · CPF {{ $a->cpfFormatado() }}</div>
            <div>Código de acesso: <span class="font-monospace fs-5 fw-bold">{{ $item['codigo'] }}</span></div>
            <div>Votação de {{ $p->inicio->format('d/m/Y H:i') }} a {{ $p->fim->format('d/m/Y H:i') }} em {{ route('votacao.entrar') }}</div>
            @if ($cel)<a class="nao-imprimir" target="_blank" rel="noopener" href="https://wa.me/55{{ $cel }}?text={{ rawurlencode("Votação ASPRA – {$p->titulo}\nMensagem automática da Comissão Eleitoral.\nPara votar, acesse " . route('votacao.entrar') . " com o seu CPF e o código de acesso: {$item['codigo']}\nPeríodo: de {$p->inicio->format('d/m/Y H:i')} a {$p->fim->format('d/m/Y H:i')}.\nO código é pessoal: não compartilhe.") }}">Enviar pelo WhatsApp</a>@endif
        </div></div>
    @endforeach
</div>
@php
    $linhasCsv = [];
    foreach ($lista as $i) {
        $linhasCsv[] = [$i['eleitor']->associado->nome, $i['eleitor']->associado->cpfFormatado(), $i['eleitor']->associado->contato?->tel_celular, $i['codigo']];
    }
@endphp
<script>
    const linhas = {{ Js::from($linhasCsv) }};
    document.getElementById('csv').onclick = () => {
        const csv = 'nome;cpf;celular;codigo\n' + linhas.map(l => l.map(v => '"' + String(v ?? '').replace(/"/g, '""') + '"').join(';')).join('\n');
        const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['\ufeff' + csv], {type: 'text/csv'})); a.download = 'codigos-votacao.csv'; a.click();
    };
</script>
</body></html>
