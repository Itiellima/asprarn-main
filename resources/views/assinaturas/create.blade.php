@extends('layouts.main')

@section('title', 'ASPRA-RN - Novo documento para assinatura')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    @php
        $linhas = old('signatarios', $sugestao['signatarios'] ?: [[]]);
        while (count($linhas) < 3) { $linhas[] = []; }
    @endphp

    <div class="container py-4">
        <a href="{{ route('assinaturas.index') }}" class="small"><i class="bi bi-arrow-left"></i> Assinaturas</a>
        <h3 class="mt-2 mb-3">Novo documento para assinatura</h3>

        <form action="{{ route('assinaturas.store') }}" method="POST" enctype="multipart/form-data">
            @csrf
            @if ($sugestao['origem'])
                <input type="hidden" name="prestacao_id" value="{{ $sugestao['origem']->id }}">
            @endif

            <div class="row g-4">
                <div class="col-lg-5">
                    <div class="card shadow-sm">
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="form-label">Título</label>
                                <input name="titulo" class="form-control" required maxlength="200" value="{{ old('titulo', $sugestao['titulo']) }}">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Descrição <small class="text-muted">(aparece para quem assina)</small></label>
                                <textarea name="descricao" rows="2" class="form-control" maxlength="1000">{{ old('descricao', $sugestao['descricao']) }}</textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">PDF</label>
                                <input type="file" name="arquivo" accept="application/pdf" class="form-control" required>
                                <div class="form-text">PDF de até 10 MB.</div>
                                @if ($sugestao['origem'])
                                    <div class="form-text">Gere o PDF em <a href="{{ route('prestacoes.imprimir', $sugestao['origem']) }}" target="_blank">Imprimir / PDF</a> da prestação e anexe aqui.</div>
                                @endif
                            </div>

                            <label class="form-label">Como assinar</label>
                            @foreach (\App\Models\AssinaturaDocumento::PROVEDORES as $chave => $rotulo)
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="provedor" id="prov_{{ $chave }}" value="{{ $chave }}" @checked(old('provedor', $rukConfigurada ? 'ruk' : 'govbr') === $chave)>
                                    <label class="form-check-label" for="prov_{{ $chave }}">{{ $rotulo }}</label>
                                </div>
                            @endforeach
                            @unless ($rukConfigurada)
                                <div class="form-text text-warning">A RUK ainda não está configurada no servidor: o envio pela RUK vai falhar até a chave ser cadastrada.</div>
                            @endunless

                            <hr>
                            <div class="form-check">
                                <input type="hidden" name="seguir_ordem" value="0">
                                <input class="form-check-input" type="checkbox" name="seguir_ordem" id="seguir_ordem" value="1" @checked(old('seguir_ordem', '1') === '1')>
                                <label class="form-check-label" for="seguir_ordem">Assinar na ordem da lista</label>
                            </div>
                            <div class="form-check">
                                <input type="hidden" name="certificado_ruk" value="0">
                                <input class="form-check-input" type="checkbox" name="certificado_ruk" id="certificado_ruk" value="1" @checked(old('certificado_ruk') === '1')>
                                <label class="form-check-label" for="certificado_ruk">RUK: aplicar o certificado institucional da RUK ao final</label>
                            </div>
                            <div class="mt-2">
                                <label class="form-label small">RUK: verificação de identidade</label>
                                <select name="verificacao" class="form-select form-select-sm">
                                    @foreach (\App\Models\AssinaturaDocumento::VERIFICACOES as $chave => $rotulo)
                                        <option value="{{ $chave }}" @selected(old('verificacao') === $chave)>{{ $rotulo }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="card shadow-sm">
                        <div class="card-header"><strong>Quem assina</strong> <small class="text-muted">(na ordem)</small></div>
                        <div class="card-body small">
                            <p class="text-muted">Escolha um usuário do sistema (o e-mail vem do cadastro) ou digite nome e e-mail de alguém de fora.
                                No gov.br, cada signatário precisa ser usuário do sistema, porque envia o PDF assinado pela própria conta.</p>
                            @foreach ($linhas as $i => $s)
                                <div class="border rounded p-2 mb-2">
                                    <div class="row g-2">
                                        <div class="col-md-6">
                                            <select name="signatarios[{{ $i }}][user_id]" class="form-select form-select-sm">
                                                <option value="">— pessoa de fora (preencha ao lado) —</option>
                                                @foreach ($usuarios as $u)
                                                    <option value="{{ $u->id }}" @selected(($s['user_id'] ?? null) == $u->id)>{{ $u->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-6"><input name="signatarios[{{ $i }}][nome]" class="form-control form-control-sm" placeholder="Nome (se de fora)" value="{{ ($s['user_id'] ?? null) ? '' : ($s['nome'] ?? '') }}"></div>
                                        <div class="col-md-5"><input name="signatarios[{{ $i }}][email]" type="email" class="form-control form-control-sm" placeholder="E-mail" value="{{ $s['email'] ?? '' }}"></div>
                                        <div class="col-md-4"><input name="signatarios[{{ $i }}][telefone]" class="form-control form-control-sm" placeholder="Celular com DDD" value="{{ $s['telefone'] ?? '' }}"></div>
                                        <div class="col-md-3">
                                            <select name="signatarios[{{ $i }}][papel]" class="form-select form-select-sm">
                                                @foreach (\App\Models\AssinaturaSignatario::PAPEIS as $chave => $rotulo)
                                                    <option value="{{ $chave }}" @selected(($s['papel'] ?? 'SIGNER') === $chave)>{{ $rotulo }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-12">
                                            <label class="me-3"><input type="checkbox" name="signatarios[{{ $i }}][whatsapp]" value="1" @checked(!empty($s['whatsapp']))> RUK: avisar por WhatsApp</label>
                                            <label><input type="checkbox" name="signatarios[{{ $i }}][usar_certificado]" value="1" @checked(!empty($s['usar_certificado']))> RUK: assinar com certificado digital</label>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                            <div class="text-muted">Linhas em branco são ignoradas. Precisa de mais? Salve e crie outro documento, ou peça para aumentar o limite.</div>
                        </div>
                    </div>
                    <div class="text-end mt-3">
                        <button class="btn btn-primary"><i class="bi bi-floppy me-1"></i> Preparar documento</button>
                        <div class="small text-muted mt-1">Nada é enviado ainda: na próxima tela você confere e envia.</div>
                    </div>
                </div>
            </div>
        </form>
    </div>
@endsection
