{{-- Timbre dos documentos (modelo geral ou do Jurídico): estilos usados no cabeçalho e no rodapé --}}
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/poppins@5/400.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/playfair-display@5/700-italic.css">
<style>
    .timbre-cab { position: relative; margin: -1.3cm -2cm .6cm -2cm; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .timbre-cab img { width: 100%; display: block; }
    /* Nome do departamento centralizado embaixo do nome da ASPRA (mesmo eixo do texto do cabeçalho) */
    .timbre-cab .timbre-depto { position: absolute; left: 59.4%; transform: translateX(-50%); top: 63%; text-align: center; white-space: nowrap;
        font-family: 'Playfair Display', Georgia, serif; font-style: italic; font-weight: 700; font-size: 17pt; color: #111; letter-spacing: .2px; line-height: 1; }
    .timbre-rod { position: relative; height: 2.55cm; margin: auto -2cm -1.5cm -2cm; font-family: 'Poppins', Arial, sans-serif; font-size: 8.6pt; color: #111;
        -webkit-print-color-adjust: exact; print-color-adjust: exact; overflow: hidden; }
    /* Linha fina azul no alto do rodapé, igual à de baixo do cabeçalho */
    .timbre-rod::before { content: ''; position: absolute; left: 0; right: 0; top: 0; height: .07cm; background: #1800ad; z-index: 2; }
    .timbre-rod .tr-bloco { position: absolute; right: 0; top: .55cm; bottom: 0; width: 46%; background: #1800ad; }
    .timbre-rod .tr-faixa { position: absolute; left: 0; right: 0; bottom: 0; height: .75cm; background: #1800ad; }
    .timbre-rod .tr-branco { position: absolute; left: 0; top: 0; bottom: .75cm; width: 58%; background: #fff; border-bottom-right-radius: .95cm; padding: .3cm 0 0 1.45cm; }
    .timbre-rod .tr-linha { display: flex; gap: .7cm; align-items: center; margin-bottom: .28cm; white-space: nowrap; }
    .timbre-rod .tr-item { display: inline-flex; align-items: center; gap: .16cm; }
    .timbre-rod .tr-linha > .tr-item:first-child { min-width: 4.7cm; } /* segunda coluna alinhada nas duas linhas */
    .timbre-rod svg { width: .42cm; height: .42cm; flex: none; }
</style>
