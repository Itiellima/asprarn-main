{{-- Editor de texto com formatação (sem biblioteca externa). Guarda o HTML no campo oculto $nome; o servidor limpa (App\Support\HtmlSeguro). --}}
@php $idEditor = 'editor_' . $nome; @endphp
<div class="border rounded editor-doc">
    <div class="btn-toolbar gap-1 p-1 border-bottom bg-light" role="toolbar" aria-label="Formatação">
        <div class="btn-group btn-group-sm">
            <button type="button" class="btn btn-outline-secondary" data-cmd="undo" title="Desfazer (Ctrl+Z)"><i class="bi bi-arrow-counterclockwise"></i></button>
            <button type="button" class="btn btn-outline-secondary" data-cmd="redo" title="Refazer (Ctrl+Y)"><i class="bi bi-arrow-clockwise"></i></button>
        </div>
        <div class="btn-group btn-group-sm">
            <button type="button" class="btn btn-outline-secondary" data-cmd="bold" title="Negrito"><i class="bi bi-type-bold"></i></button>
            <button type="button" class="btn btn-outline-secondary" data-cmd="italic" title="Itálico"><i class="bi bi-type-italic"></i></button>
            <button type="button" class="btn btn-outline-secondary" data-cmd="underline" title="Sublinhado"><i class="bi bi-type-underline"></i></button>
            <button type="button" class="btn btn-outline-secondary" data-cmd="strikeThrough" title="Tachado"><i class="bi bi-type-strikethrough"></i></button>
            <button type="button" class="btn btn-outline-secondary" data-cmd="superscript" title="Sobrescrito (ex.: 1º)"><i class="bi bi-superscript"></i></button>
        </div>
        <div class="btn-group btn-group-sm">
            <button type="button" class="btn btn-outline-secondary" data-cmd="formatBlock" data-val="h3" title="Título">T</button>
            <button type="button" class="btn btn-outline-secondary" data-cmd="formatBlock" data-val="p" title="Parágrafo normal">¶</button>
            <button type="button" class="btn btn-outline-secondary" data-cmd="formatBlock" data-val="blockquote" title="Citação"><i class="bi bi-quote"></i></button>
        </div>
        <div class="btn-group btn-group-sm">
            <button type="button" class="btn btn-outline-secondary" data-cmd="insertUnorderedList" title="Lista"><i class="bi bi-list-ul"></i></button>
            <button type="button" class="btn btn-outline-secondary" data-cmd="insertOrderedList" title="Lista numerada"><i class="bi bi-list-ol"></i></button>
            <button type="button" class="btn btn-outline-secondary" data-cmd="outdent" title="Diminuir recuo"><i class="bi bi-text-indent-right"></i></button>
            <button type="button" class="btn btn-outline-secondary" data-cmd="indent" title="Aumentar recuo (citação)"><i class="bi bi-text-indent-left"></i></button>
        </div>
        <div class="btn-group btn-group-sm">
            <button type="button" class="btn btn-outline-secondary" data-cmd="justifyLeft" title="Alinhar à esquerda"><i class="bi bi-text-left"></i></button>
            <button type="button" class="btn btn-outline-secondary" data-cmd="justifyCenter" title="Centralizar"><i class="bi bi-text-center"></i></button>
            <button type="button" class="btn btn-outline-secondary" data-cmd="justifyRight" title="Alinhar à direita"><i class="bi bi-text-right"></i></button>
            <button type="button" class="btn btn-outline-secondary" data-cmd="justifyFull" title="Justificar"><i class="bi bi-justify"></i></button>
        </div>
        <div class="btn-group btn-group-sm">
            <button type="button" class="btn btn-outline-secondary" data-tabela title="Inserir tabela"><i class="bi bi-table"></i></button>
            <button type="button" class="btn btn-outline-secondary" data-cmd="insertHorizontalRule" title="Linha separadora"><i class="bi bi-hr"></i></button>
            <button type="button" class="btn btn-outline-secondary" data-cmd="removeFormat" title="Limpar formatação"><i class="bi bi-eraser"></i></button>
        </div>
    </div>
    {{-- Área no padrão do editor do PJe: folha A4 branca, Times New Roman 12, justificado, entrelinha 1,5 e recuo de 1,5 cm --}}
    <div class="bg-secondary-subtle p-3" style="max-height: 70vh; overflow: auto">
        <div id="{{ $idEditor }}" class="texto-editor bg-white shadow-sm mx-auto" contenteditable="true" spellcheck="true" lang="pt-BR"
            style="max-width: 21cm; min-height: 29.7cm; padding: 2.5cm 2cm 2cm 3cm; outline: none; text-align: justify; font-family: 'Times New Roman', Times, serif; font-size: 12pt; line-height: 1.5">{!! $valor !!}</div>
    </div>
</div>
<input type="hidden" name="{{ $nome }}" id="{{ $idEditor }}_campo">
<style>
    .texto-editor p { margin-bottom: .6rem; text-indent: 1.5cm; }
    .texto-editor table { border-collapse: collapse; width: 100%; margin: .5rem 0; }
    .texto-editor td, .texto-editor th { border: 1px solid #999; padding: 4px 6px; }
    .texto-editor blockquote { margin-left: 4cm; font-size: .92em; }
</style>
<script>
    (function () {
        const area = document.getElementById(@json($idEditor));
        const campo = document.getElementById(@json($idEditor . '_campo'));
        const form = area.closest('form');
        area.closest('.editor-doc').querySelectorAll('[data-cmd]').forEach(b => b.addEventListener('click', () => {
            area.focus();
            if (b.dataset.cmd === 'indent') { document.execCommand('formatBlock', false, '<blockquote>'); return; }
            if (b.dataset.cmd === 'outdent') { document.execCommand('formatBlock', false, '<p>'); return; }
            document.execCommand(b.dataset.cmd, false, b.dataset.val ? '<' + b.dataset.val + '>' : null);
        }));
        area.closest('.editor-doc').querySelector('[data-tabela]').addEventListener('click', () => {
            const l = parseInt(prompt('Quantas linhas?', '3'), 10), c = parseInt(prompt('Quantas colunas?', '2'), 10);
            if (!l || !c || l > 50 || c > 10) return;
            let html = '<table><tbody>';
            for (let i = 0; i < l; i++) { html += '<tr>' + '<td>&nbsp;</td>'.repeat(c) + '</tr>'; }
            area.focus();
            document.execCommand('insertHTML', false, html + '</tbody></table><p><br></p>');
        });
        // Colar como texto simples (evita trazer formatação estranha de outros programas)
        area.addEventListener('paste', e => {
            e.preventDefault();
            const texto = (e.clipboardData || window.clipboardData).getData('text/plain');
            document.execCommand('insertHTML', false, texto.split(/\n{2,}/).map(p => '<p>' + p.replace(/[&<>]/g, s => ({'&': '&amp;', '<': '&lt;', '>': '&gt;'}[s])).replace(/\n/g, '<br>') + '</p>').join(''));
        });
        form.addEventListener('submit', e => {
            campo.value = area.innerHTML;
            if (!area.innerText.trim() && !@json($permiteVazio ?? false)) { e.preventDefault(); alert('Escreva o texto do documento.'); }
        });
    })();
</script>
