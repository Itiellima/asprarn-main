{{-- Qualificação do associado nas declarações da ACP. Todos os campos podem ser corrigidos antes de imprimir. --}}
@php
    $e = $associado->endereco;
    $endereco = collect([
        $e?->logradouro,
        $e?->nmr ? 'nº ' . $e->nmr : null,
        $e?->complemento,
        $e?->bairro ? 'Bairro ' . $e->bairro : null,
        $e?->cidade ? $e->cidade . ($e->uf ? '/' . mb_strtoupper($e->uf) : '') : null,
        $e?->cep ? 'CEP ' . $e->cep : null,
    ])->filter(fn ($parte) => filled($parte))->implode(', ');

    $rg = trim(($associado->rg ?? '') . ' ' . ($associado->org_expedidor ?? ''));
@endphp
Eu, <span class="campo" contenteditable="true" data-placeholder="NOME DO ASSOCIADO">{{ mb_strtoupper($associado->nome ?? '') }}</span>,
<span class="campo" contenteditable="true" data-placeholder="brasileiro(a)">brasileiro</span>,
<span class="campo" contenteditable="true" data-placeholder="estado civil">{{ mb_strtolower($associado->estado_civil ?? '') }}</span>,
Policial Militar do Estado do Rio Grande do Norte, portador do RG nº
<span class="campo" contenteditable="true" data-placeholder="0.000 PM/RN">{{ $rg }}</span>,
inscrito no CPF nº
<span class="campo" contenteditable="true" data-placeholder="000.000.000-00">{{ $associado->cpf ?? '' }}</span>,
residente e domiciliado na
<span class="campo" contenteditable="true" data-placeholder="rua, nº, complemento, bairro, cidade/UF, CEP">{{ $endereco }}</span>,
