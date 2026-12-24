{{-- Caso do Jurídico ligado a um atendimento (agenda ou WhatsApp). Parâmetros: $caso (ou null), $acao (rota do POST), $titulo (sugestão) --}}
@php $tiposCaso = \App\Models\Juridico\TipoCaso::where('ativo', true)->orderBy('nome')->get(['id', 'nome']); @endphp
<div class="card shadow-sm mb-3">
    <div class="card-header bg-primary text-white"><i class="bi bi-bank2 me-1"></i> Caso no Jurídico</div>
    <div class="card-body small">
        @if ($caso)
            <a href="{{ auth()->user()->ehEquipeJuridica() ? route('juridico.casos.show', $caso) : '#' }}" class="fw-semibold">{{ $caso->numero }}</a>
            · {{ $caso->titulo }}
            <div><span class="badge bg-{{ $caso->etapaCor() }}">{{ $caso->etapaDescricao() }}</span></div>
        @elseif (auth()->user()->ehEquipeJuridica())
            <div class="text-muted mb-2">Abre o caso já com o associado e com o histórico deste atendimento anotado (só a equipe vê).</div>
            <form method="POST" action="{{ $acao }}">@csrf
                <div class="btn-group btn-group-sm w-100 mb-2" role="group">
                    <input type="radio" class="btn-check" name="acao" id="acaoNovo" value="novo" checked onchange="document.getElementById('casoNovo').hidden=false;document.getElementById('casoExistente').hidden=true">
                    <label class="btn btn-outline-primary" for="acaoNovo">Abrir caso novo</label>
                    <input type="radio" class="btn-check" name="acao" id="acaoExistente" value="existente" onchange="document.getElementById('casoNovo').hidden=true;document.getElementById('casoExistente').hidden=false">
                    <label class="btn btn-outline-primary" for="acaoExistente">Ligar a caso existente</label>
                </div>
                <div id="casoNovo">
                    <select name="tipo_id" class="form-select form-select-sm mb-1">
                        <option value="">Tipo do caso…</option>
                        @foreach ($tiposCaso as $t)<option value="{{ $t->id }}">{{ $t->nome }}</option>@endforeach
                    </select>
                    <input name="titulo" class="form-control form-control-sm mb-1" maxlength="250" placeholder="Título (opcional)" value="{{ $titulo ?? '' }}">
                </div>
                <div id="casoExistente" hidden>
                    <input name="numero" class="form-control form-control-sm mb-1" placeholder="Número do caso: JUR-000123/2026">
                </div>
                <button class="btn btn-sm btn-primary w-100">Confirmar</button>
            </form>
        @else
            <div class="text-muted">Nenhum caso aberto. Quem abre casos é a equipe jurídica.</div>
        @endif
    </div>
</div>
