{{-- Timbre dos documentos (modelo geral ou do Jurídico): estilos usados no cabeçalho e no rodapé --}}
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/poppins@5/400.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/playfair-display@5/700-italic.css">
<style>
    .timbre-cab { position: relative; margin: -1.3cm -2cm .6cm -2cm; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .timbre-cab img { width: 100%; display: block; }
    .timbre-cab .timbre-depto { position: absolute; right: 1.55cm; top: 61%; font-family: 'Playfair Display', Georgia, serif; font-style: italic;
        font-weight: 700; font-size: 17pt; color: #111; letter-spacing: .2px; line-height: 1; }
    .timbre-rod { position: relative; height: 2.55cm; margin: auto -2cm -1.5cm -2cm; font-family: 'Poppins', Arial, sans-serif; font-size: 8.6pt; color: #111;
        -webkit-print-color-adjust: exact; print-color-adjust: exact; overflow: hidden; }
    .timbre-rod .tr-bloco { position: absolute; right: 0; top: .55cm; bottom: 0; width: 46%; background: #1800ad; }
    .timbre-rod .tr-faixa { position: absolute; left: 0; right: 0; bottom: 0; height: .75cm; background: #1800ad; }
    .timbre-rod .tr-branco { position: absolute; left: 0; top: 0; bottom: .75cm; width: 58%; background: #fff; border-bottom-right-radius: .95cm; padding: .16cm 0 0 1.45cm; }
    .timbre-rod .tr-linha { display: flex; gap: .55cm; align-items: center; margin-bottom: .1cm; white-space: nowrap; }
    .timbre-rod .tr-item { display: inline-flex; align-items: center; gap: .16cm; }
    .timbre-rod svg { width: .42cm; height: .42cm; flex: none; }
</style>
