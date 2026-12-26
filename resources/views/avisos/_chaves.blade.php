{{-- Chaves de por onde o associado recebe os avisos ($a = associado) --}}
<div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" checked disabled id="av-sis">
    <label class="form-check-label" for="av-sis"><i class="bi bi-bell"></i> <b>No sistema</b> (Minha Página) – sempre ligado</label></div>
<div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" name="aviso_whatsapp" value="1" id="av-wpp" @checked($a->aviso_whatsapp)>
    <label class="form-check-label" for="av-wpp"><i class="bi bi-whatsapp text-success"></i> <b>WhatsApp</b>{{ isset($telefone) && $telefone !== 'sem telefone' ? ' – ' . $telefone : '' }}</label></div>
<div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" name="aviso_email" value="1" id="av-email" @checked($a->aviso_email)>
    <label class="form-check-label" for="av-email"><i class="bi bi-envelope"></i> <b>E-mail</b>{{ $a->contato?->email ? ' – ' . $a->contato->email : '' }}</label></div>
<div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" name="aviso_app" value="1" id="av-app" @checked($a->aviso_app ?? true)>
    <label class="form-check-label" for="av-app"><i class="bi bi-phone"></i> <b>Notificação no celular</b> (app da ASPRA){{ isset($aparelhos) ? ' – ' . ($aparelhos ? $aparelhos . ' aparelho(s) ativado(s)' : 'nenhum aparelho ativado ainda') : '' }}</label></div>
<hr>
<div class="form-check form-switch mb-1"><input class="form-check-input" type="checkbox" role="switch" name="aviso_divulgacoes" value="1" id="av-div" @checked($a->aviso_divulgacoes)>
    <label class="form-check-label" for="av-div"><i class="bi bi-megaphone"></i> <b>Divulgações</b> por WhatsApp/e-mail (eventos, campanhas, novos convênios)</label></div>
<div class="small text-muted">Expedientes e informações importantes (convocações, editais, seus pedidos, pagamentos) seguem as chaves acima.</div>
@if ($a->avisos_alterados_em)
    <div class="small text-muted mt-2">Última alteração em {{ $a->avisos_alterados_em->format('d/m/Y H:i') }}{{ $a->avisos_alterados_por && $a->avisos_alterados_por !== auth()->id() ? ' (pela equipe da ASPRA)' : '' }}.</div>
@endif
