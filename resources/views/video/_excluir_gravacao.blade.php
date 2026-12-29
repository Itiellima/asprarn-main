{{-- $acao (endereço), $rotulo --}}
<details class="d-inline-block align-top">
    <summary class="small text-danger" style="cursor:pointer">{{ $rotulo }}</summary>
    <form method="POST" action="{{ $acao }}" class="border rounded p-2 mt-1 bg-white" style="max-width:320px" onsubmit="return confirm('Excluir esta gravação? O vídeo é apagado de vez e não há como desfazer.')">@csrf @method('DELETE')
        <label class="form-label small mb-1 w-100">Motivo
            <input name="motivo" class="form-control form-control-sm" minlength="5" maxlength="200" required placeholder="Ex.: pedido do associado"></label>
        <button class="btn btn-sm btn-danger">{{ $rotulo }}</button>
    </form>
</details>
