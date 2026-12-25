<form method="POST" action="{{ $m ? route('juridico.modelos.update', $m) : route('juridico.modelos.store') }}" enctype="multipart/form-data" class="row g-2">@csrf @if ($m) @method('PUT') @endif
    <div class="col-md-6"><label class="form-label small">Nome</label><input name="nome" value="{{ $m?->nome }}" class="form-control" required></div>
    <div class="col-md-3"><label class="form-label small">Categoria</label><select name="categoria" class="form-select">@foreach (\App\Models\Juridico\Modelo::CATEGORIAS as $k => $v)<option value="{{ $k }}" @selected($m?->categoria === $k)>{{ $v }}</option>@endforeach</select></div>
    <div class="col-md-3"><label class="form-label small">Tipo de caso</label><select name="tipo_id" class="form-select"><option value="">Qualquer</option>@foreach ($tipos as $t)<option value="{{ $t->id }}" @selected($m?->tipo_id === $t->id)>{{ $t->nome }}</option>@endforeach</select></div>
    <div class="col-12"><label class="form-label small">Descrição</label><input name="descricao" value="{{ $m?->descricao }}" class="form-control"></div>
    <div class="col-md-6"><label class="form-label small">Word (.docx){{ $m ? ' – só se for trocar' : '' }}</label><input type="file" name="arquivo_word" accept=".docx" class="form-control" @required(!$m)></div>
    <div class="col-md-6"><label class="form-label small">Visual Law (.docx, opcional)</label><input type="file" name="arquivo_visual_law" accept=".docx" class="form-control"></div>
    <div class="col-12"><label class="form-label small">Orientações para a IA (opcional): teses, estrutura, pedidos de praxe, o que não fazer</label><textarea name="instrucoes_ia" rows="2" class="form-control">{{ $m?->instrucoes_ia }}</textarea></div>
    <div class="col-md-6"><div class="form-check"><input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1" class="form-check-input" id="at{{ $m?->id }}" @checked(!$m || $m->ativo)><label for="at{{ $m?->id }}" class="form-check-label small">Ativo</label></div></div>
    <div class="col-md-6 text-end"><button class="btn btn-primary">{{ $m ? 'Salvar' : 'Cadastrar' }}</button></div>
</form>
