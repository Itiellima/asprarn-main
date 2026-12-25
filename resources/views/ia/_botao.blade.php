{{--
  Botão "Pedir à IA". Parâmetros:
    funcao        redigir | revisar | resumir_processo | sugerir_resposta | resumir_caso | assistente
    rotulo        texto do botão
    contextoTipo  protocolo_processo | whatsapp_conversa | juridico_caso (opcional)
    contextoId    id (opcional)
    alvo          'editor:<id do editor>' (insere no editor) | 'campo:<seletor>' (preenche o campo) | null (só mostra)
    pedeInstrucao true para mostrar a caixa "o que você quer"
    lerDe         'editor:<id>' para mandar o texto do editor junto (revisar/redigir)
--}}
@php
    $ia = app(\App\Services\Ia\IaService::class);
    $idIa = 'ia_' . $funcao . '_' . substr(md5(($contextoTipo ?? '') . ($contextoId ?? '') . ($alvo ?? '')), 0, 6);
@endphp
@if ($ia->pode(auth()->user(), $funcao))
    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#{{ $idIa }}">
        <i class="bi bi-stars"></i> {{ $rotulo }}
    </button>
    <div class="collapse mt-2" id="{{ $idIa }}">
        <div class="card card-body small border-primary-subtle bg-primary-subtle bg-opacity-25">
            @if ($pedeInstrucao ?? false)
                <textarea class="form-control form-control-sm mb-2 ia-instrucao" rows="2" maxlength="4000"
                    placeholder="{{ $placeholder ?? 'Diga à IA o que você quer' }}"></textarea>
            @endif
            @if (!empty($contextoTipo) && $ia->config()->podeLiberar(auth()->user()))
                <div class="mb-2">
                    <div class="form-check"><input class="form-check-input ia-liberar" type="checkbox" id="{{ $idIa }}_lib">
                        <label class="form-check-label" for="{{ $idIa }}_lib"><i class="bi bi-unlock"></i> Liberar os dados pessoais do associado para a IA nesta vez</label></div>
                    <input class="form-control form-control-sm mt-1 ia-motivo d-none" maxlength="500" placeholder="Motivo da liberação (fica na auditoria com o seu nome)">
                </div>
            @endif
            <div class="d-flex gap-2 align-items-center">
                <button type="button" class="btn btn-sm btn-primary ia-pedir">Pedir</button>
                <span class="text-muted ia-status"></span>
            </div>
            <div class="ia-resultado d-none mt-2">
                <div class="alert alert-warning py-1 px-2 mb-2"><i class="bi bi-exclamation-triangle"></i> Texto gerado por IA: confira tudo antes de usar. Quem assina ou envia é você.</div>
                <div class="ia-texto bg-white border rounded p-2" style="white-space: pre-wrap; max-height: 320px; overflow: auto"></div>
                @if (!empty($alvo))
                    <button type="button" class="btn btn-sm btn-success mt-2 ia-usar"><i class="bi bi-check2"></i> {{ str_starts_with($alvo, 'editor:') ? 'Colocar no texto' : 'Usar na resposta' }}</button>
                @endif
                <button type="button" class="btn btn-sm btn-outline-secondary mt-2 ia-copiar">Copiar</button>
            </div>
        </div>
    </div>
    <script>
        (function () {
            const caixa = document.getElementById(@json($idIa));
            let ultimo = null;
            const lib = caixa.querySelector('.ia-liberar'), mot = caixa.querySelector('.ia-motivo');
            if (lib) lib.addEventListener('change', () => mot.classList.toggle('d-none', !lib.checked));
            caixa.querySelector('.ia-pedir').addEventListener('click', async function () {
                const status = caixa.querySelector('.ia-status');
                const instr = caixa.querySelector('.ia-instrucao');
                const lerDe = @json($lerDe ?? null);
                let texto = '';
                if (lerDe && lerDe.startsWith('editor:')) { const ed = document.getElementById(lerDe.slice(7)); texto = ed ? ed.innerText : ''; }
                this.disabled = true; status.textContent = 'A IA está escrevendo…';
                try {
                    const r = await fetch(@json(route('ia.gerar')), {
                        method: 'POST',
                        headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token())},
                        body: JSON.stringify({funcao: @json($funcao), instrucao: instr ? instr.value : '', texto: texto,
                            contexto_tipo: @json($contextoTipo ?? null), contexto_id: @json($contextoId ?? null),
                            liberar_dados: lib ? lib.checked : false, motivo_liberacao: mot ? mot.value : null})
                    });
                    const j = await r.json();
                    if (!r.ok) { status.textContent = j.erro || (j.message ?? 'Não foi possível.'); return; }
                    ultimo = j; status.textContent = '';
                    caixa.querySelector('.ia-texto').textContent = j.texto;
                    caixa.querySelector('.ia-resultado').classList.remove('d-none');
                } catch (e) { status.textContent = 'Sem resposta. Tente de novo.'; }
                finally { this.disabled = false; }
            });
            caixa.querySelector('.ia-copiar').addEventListener('click', () => { if (ultimo) navigator.clipboard.writeText(ultimo.texto); });
            const usar = caixa.querySelector('.ia-usar');
            if (usar) usar.addEventListener('click', function () {
                if (!ultimo) return;
                const alvo = @json($alvo ?? '');
                if (alvo.startsWith('editor:')) {
                    const ed = document.getElementById(alvo.slice(7));
                    if (!ed) return;
                    if (@json($funcao) === 'revisar' || !ed.innerText.trim() || confirm('Trocar o texto atual pelo texto da IA? (Cancelar = acrescentar no fim)')) { ed.innerHTML = ultimo.html; }
                    else { ed.insertAdjacentHTML('beforeend', ultimo.html); }
                } else if (alvo.startsWith('campo:')) {
                    const campo = document.querySelector(alvo.slice(6));
                    if (campo) { campo.value = ultimo.texto; campo.focus(); }
                }
            });
        })();
    </script>
@endif
