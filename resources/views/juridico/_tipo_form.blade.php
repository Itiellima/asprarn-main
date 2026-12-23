<form method="POST" action="{{ $t ? route('juridico.tipos.update', $t) : route('juridico.tipos.store') }}" class="row g-2">@csrf @if ($t) @method('PUT') @endif
    <div class="col-md-6"><label class="form-label small">Nome</label><input name="nome" value="{{ $t?->nome }}" class="form-control" required></div>
    <div class="col-md-4"><label class="form-label small">Categoria</label><select name="categoria" class="form-select">@foreach (\App\Models\Juridico\TipoCaso::CATEGORIAS as $k => $v)<option value="{{ $k }}" @selected($t?->categoria === $k)>{{ $v }}</option>@endforeach</select></div>
    <div class="col-md-2 d-flex align-items-end"><div class="form-check"><input type="checkbox" name="ativo" value="1" class="form-check-input" @checked(!$t || $t->ativo)><label class="form-check-label small">Ativo</label></div></div>
    <div class="col-md-7"><label class="form-label small">Perguntas da triagem</label><textarea name="perguntas_texto" rows="5" class="form-control font-monospace small">{{ $txtPerg($t) }}</textarea></div>
    <div class="col-md-5"><label class="form-label small">Documentos exigidos (um por linha)</label><textarea name="documentos_texto" rows="5" class="form-control small">{{ implode("\n", $t?->documentos_exigidos ?? []) }}</textarea></div>
    <div class="col-12"><button class="btn btn-primary btn-sm">{{ $t ? 'Salvar' : 'Criar tipo' }}</button></div>
</form>
