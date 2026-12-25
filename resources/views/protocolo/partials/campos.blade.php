{{-- Campos a mais do tipo de processo (cadastrados em Protocolo → Configurar). Mostra só os do tipo escolhido no select[name=tipo_id].
     Parâmetros: $tipos (com ->campos) e, na edição, $valores [campo_id => valor] --}}
@php $valores = $valores ?? []; @endphp
<div id="camposDoTipo">
    @foreach ($tipos as $t)
        @if ($t->campos->isNotEmpty())
            <div class="grupo-campos row g-2 mb-3" data-tipo="{{ $t->id }}" hidden>
                @foreach ($t->campos as $c)
                    @php $nome = "campos[c{$c->id}]"; $v = old("campos.c{$c->id}", $valores[$c->id] ?? null); @endphp
                    <div class="{{ $c->formato === 'texto_longo' ? 'col-12' : 'col-md-6' }}">
                        <label class="form-label">{{ $c->rotulo }}@if ($c->obrigatorio) <span class="text-danger">*</span>@endif</label>
                        @switch($c->formato)
                            @case('texto_longo')
                                <textarea name="{{ $nome }}" rows="3" class="form-control" maxlength="5000" @required($c->obrigatorio)>{{ $v }}</textarea>
                                @break
                            @case('lista')
                                <select name="{{ $nome }}" class="form-select" @required($c->obrigatorio)>
                                    <option value="">—</option>
                                    @foreach ($c->listaOpcoes() as $op)<option @selected($v === $op)>{{ $op }}</option>@endforeach
                                </select>
                                @break
                            @case('sim_nao')
                                <select name="{{ $nome }}" class="form-select" @required($c->obrigatorio)>
                                    <option value="">—</option><option value="sim" @selected($v === 'sim')>Sim</option><option value="nao" @selected($v === 'nao')>Não</option>
                                </select>
                                @break
                            @case('data')
                                <input type="date" name="{{ $nome }}" class="form-control" value="{{ $v }}" @required($c->obrigatorio)>
                                @break
                            @case('numero')
                                <input type="number" step="any" name="{{ $nome }}" class="form-control" value="{{ $v }}" @required($c->obrigatorio)>
                                @break
                            @default
                                <input name="{{ $nome }}" class="form-control" maxlength="500" value="{{ $v }}" @required($c->obrigatorio)
                                    @if ($c->formato === 'valor') placeholder="0,00" inputmode="decimal" @endif>
                        @endswitch
                        @error("c{$c->id}")<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>
                @endforeach
            </div>
        @endif
    @endforeach
</div>
<script>
    (function () {
        const sel = document.querySelector('select[name=tipo_id]');
        const mostrar = () => document.querySelectorAll('#camposDoTipo .grupo-campos').forEach(g => {
            const ativo = sel && g.dataset.tipo === sel.value;
            g.hidden = !ativo;
            g.querySelectorAll('input,select,textarea').forEach(i => i.disabled = !ativo);
        });
        if (sel) { sel.addEventListener('change', mostrar); mostrar(); }
    })();
</script>
