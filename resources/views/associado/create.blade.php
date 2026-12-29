@extends('layouts.main')

@section('title', 'AspraRN - Formulário de Cadastro')

@section('content')
    <style>
        .was-validated .form-control:valid,
        .was-validated .form-select:valid,
        .form-control.is-valid,
        .form-select.is-valid {
            background-image: none !important;
        }
    </style>

    <div class="container">

        <div class="container mb-3 text-center">

            @if ($associado->id)
                <div class="alert alert-success" role="alert">
                    <h1 class="alert-heading">Ficha do Associado</h1>
                    <p><strong>{{ $associado->nome }}</strong></p>
                </div>
            @else
                <h1 class="alert alert-primary" role="alert">Formulário de cadastro ASPRA RN!</h1>
            @endif
        </div>


        <div class="container mb-3">
            <div class="container">

                <fieldset id="formFields" @if ($associado->exists) disabled @endif>
                    <form id="myForm" class="needs-validation" novalidate enctype="multipart/form-data"
                        action="{{ $associado->id ? route('associado.update', $associado->id) : route('associado.store') }}"
                        method="POST">
                        @csrf
                        @if ($associado->id)
                            @method('PUT')
                        @endif


                        {{-- DADOS PESSOAIS --}}
                        <div class="container row m-1 border-bottom border-primary">
                            <h2>Dados pessoais</h2>
                            <div class="mb-3 col-md-6 col-sm-6">
                                <label for="formGroup" class="form-label">Nome: *</label>
                                <input type="text" class="form-control " id="nome" name="nome"
                                    placeholder="Insira seu nome completo" required autofocus
                                    oninput="this.value = this.value.toUpperCase()"
                                    value="{{ old('nome', $associado->nome) }}">
                                <div class="invalid-feedback">
                                    Insira seu nome completo.
                                </div>
                            </div>
                            <div class="mb-3 col-md-3 col-sm-6">
                                <label for="formGroup" class="form-label">CPF: *</label>
                                <input type="text" class="form-control " id="cpf" name="cpf"
                                    placeholder="000.000.000-00" required value="{{ old('cpf', $associado->cpf) }}"
                                    minlength="11">
                                <div class="invalid-feedback">
                                    CPF invalido.
                                </div>
                            </div>
                            <div class="mb-3 col-md-3 col-sm-6">
                                <label for="formGroup" class="form-label">RG: *</label>
                                <input type="text" class="form-control " id="rg" name="rg"
                                    placeholder="Insira o número do RG" required value="{{ old('rg', $associado->rg) }}">
                                <div class="invalid-feedback">
                                    Insira o seu RG.
                                </div>
                            </div>
                            <div class="mb-3 col-md-3 col-sm-6">
                                <label for="formGroup" class="form-label">Órgão expedidor: *</label>
                                <input type="text" class="form-control " id="org_expedidor" name="org_expedidor"
                                    placeholder="Órgão expedidor" required
                                    value="{{ old('org_expedidor', $associado->org_expedidor) }}">
                                <div class="invalid-feedback">
                                    Insira o orgão expedidor do seu RG.
                                </div>
                            </div>

                            <div class="mb-3 col-md-3 col-sm-6">
                                <label for="formGroup" class="form-label">Data de nascimento: *</label>
                                <input type="date" class="form-control " id="dt_nasc" name="dt_nasc" required
                                    value="{{ old('dt_nasc', $associado->dt_nasc?->format('Y-m-d')) }}">
                                <div class="invalid-feedback">
                                    Data invalida.
                                </div>
                            </div>
                            <div class="mb-3 col-md-3 col-sm-6">
                                <label for="formGroup" class="form-label">Estado civil:</label>
                                <select class="form-select" name="estado_civil" id="estado_civil">
                                    <option value="">Selecione</option>
                                    <option value="solteiro"
                                        {{ old('estado_civil', $associado->estado_civil) == 'solteiro' ? 'selected' : '' }}>
                                        Solteiro(a)
                                    </option>
                                    <option value="casado"
                                        {{ old('estado_civil', $associado->estado_civil) == 'casado' ? 'selected' : '' }}>
                                        Casado(a)
                                    </option>
                                    <option value="uniao_estavel"
                                        {{ old('estado_civil', $associado->estado_civil) == 'uniao_estavel' ? 'selected' : '' }}>
                                        União Estável
                                    </option>
                                    <option value="divorciado"
                                        {{ old('estado_civil', $associado->estado_civil) == 'divorciado' ? 'selected' : '' }}>
                                        Divorciado(a)
                                    </option>
                                    <option value="viuvo"
                                        {{ old('estado_civil', $associado->estado_civil) == 'viuvo' ? 'selected' : '' }}>
                                        Viúvo(a)
                                    </option>
                                    <option value="outro"
                                        {{ old('estado_civil', $associado->estado_civil) == 'outro' ? 'selected' : '' }}>
                                        Outro
                                    </option>
                                </select>
                            </div>
                            <div class="mb-3 col-md-3 col-sm-6">
                                <label for="formGroup" class="form-label">Grau de Instrução:</label>
                                <select class="form-select " name="grau_instrucao" id="grau_instrucao">
                                    <option selected value="">Selecione</option>
                                    <option value="fundamental_completo"
                                        {{ old('grau_instrucao', $associado->grau_instrucao) == 'fundamental_completo' ? 'selected' : '' }}>
                                        Ensino
                                        fundamental completo</option>
                                    <option value="fundamental_incompleto"
                                        {{ old('grau_instrucao', $associado->grau_instrucao) == 'fundamental_incompleto' ? 'selected' : '' }}>
                                        Ensino
                                        fundamental incompleto</option>
                                    <option value="medio_completo"
                                        {{ old('grau_instrucao', $associado->grau_instrucao) == 'medio_completo' ? 'selected' : '' }}>
                                        Ensino médio completo
                                    </option>
                                    <option value="medio_incompleto"
                                        {{ old('grau_instrucao', $associado->grau_instrucao) == 'medio_incompleto' ? 'selected' : '' }}>
                                        Ensino médio
                                        incompleto</option>
                                    <option value="superior_completo"
                                        {{ old('grau_instrucao', $associado->grau_instrucao) == 'superior_completo' ? 'selected' : '' }}>
                                        Ensino superior
                                        completo</option>
                                    <option value="superior_incompleto"
                                        {{ old('grau_instrucao', $associado->grau_instrucao) == 'superior_incompleto' ? 'selected' : '' }}>
                                        Ensino superior
                                        incompleto</option>
                                    <option value="pos_graduacao"
                                        {{ old('pos_graduacao', $associado->grau_instrucao) == 'pos_graduacao' ? 'selected' : '' }}>
                                        Pós-graduação</option>
                                    <option value="mestrado"
                                        {{ old('mestrado', $associado->grau_instrucao) == 'mestrado' ? 'selected' : '' }}>
                                        Mestrado
                                    </option>
                                    <option value="doutorado"
                                        {{ old('doutorado', $associado->grau_instrucao) == 'doutorado' ? 'selected' : '' }}>
                                        Doutorado
                                    </option>
                                </select>
                            </div>
                            <div class="mb-3 col-md-6 col-sm-6">
                                <label for="formGroup" class="form-label">Nome do pai:</label>
                                <input type="text" class="form-control " id="nome_pai" name="nome_pai"
                                    placeholder="Insira o nome do pai"
                                    value="{{ old('nome_pai', $associado->nome_pai) }}">
                            </div>
                            <div class="mb-3 col-md-6 col-sm-6">
                                <label for="formGroup" class="form-label">Nome da Mãe:</label>
                                <input type="text" class="form-control " id="nome_mae" name="nome_mae"
                                    placeholder="Insira o nome da mãe"
                                    value="{{ old('nome_mae', $associado->nome_mae) }}">
                            </div>
                            <div class="mb-3 col-md-6 col-sm-6">
                                <label for="formGroup" class="form-label">Data de Filiação:</label>
                                <input type="date" class="form-control " id="dt_inclusao" name="dt_inclusao"
                                    placeholder="Insira a data de filiação"
                                    value="{{ old('dt_inclusao', $associado->dt_inclusao) }}">
                            </div>
                        </div>

                        {{-- Endereço --}}
                        @include('associado.formComponents.endereco')
                        {{-- <div class="container row border-bottom border-primary mt-3 m-1">
                            <h2>Endereço</h2>
                            <div class="mb-3 col-md-3 col-sm-6">
                                <label for="formGroup" class="form-label">CEP:</label>
                                <input type="number" class="form-control " id="cep" name="cep"
                                    placeholder="59000-000 apenas números"
                                    value="{{ old('cep', $associado->endereco?->cep) }}">
                            </div>
                            <div class="mb-3 col-md-9 col-sm-6">
                                <label for="formGroup" class="form-label">Logradouro:</label>
                                <input type="text" class="form-control " id="logradouro" name="logradouro"
                                    placeholder="Rua..."
                                    value="{{ old('logradouro', $associado->endereco?->logradouro) }}">
                            </div>
                            <div class="mb-3 col-md-3 col-sm-6">
                                <label for="formGroup" class="form-label">Número:</label>
                                <input type="text" class="form-control " id="nmr" name="nmr"
                                    placeholder="Número da residência" required
                                    value="{{ old('nmr', $associado->endereco?->nmr) }}">
                            </div>
                            <div class="mb-3 col-md-3 col-sm-6">
                                <label for="formGroup" class="form-label">Bairro:</label>
                                <input type="text" class="form-control " id="bairro" name="bairro"
                                    placeholder="Insira o nome do bairro" required
                                    value="{{ old('bairro', $associado->endereco?->bairro) }}">
                            </div>

                            <div class="mb-3 col-md-3 col-sm-6">
                                <label class="form-label">UF</label>
                                <select id="uf" name="uf" class="form-select">
                                    <option value="">Selecione a UF</option>

                                    @foreach ($ufs as $uf)
                                        <option value="{{ $uf['sigla'] }}"
                                            {{ old('uf', $associado->endereco->uf ?? '') == $uf['sigla'] ? 'selected' : '' }}>
                                            {{ $uf['sigla'] }} - {{ $uf['nome'] }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="mb-3 col-md-3 col-sm-6">
                                <label class="form-label">Cidade</label>
                                <select id="cidade" name="cidade" class="form-select" disabled>
                                    <option value="">Selecione a UF primeiro</option>
                                </select>
                            </div>

                            <div class="mb-3 col-md-12 col-sm-6">
                                <label for="formGroup" class="form-label">Complemento:</label>
                                <input type="text" class="form-control " id="complemento" name="complemento"
                                    placeholder="Ponto de referência"
                                    value="{{ old('complemento', $associado->endereco?->complemento) }}">
                            </div>
                        </div> --}}

                        {{-- Contato --}}
                        <div class="container row border-bottom border-primary mt-3 m-1">
                            <h2>Contato</h2>
                            <div class="mb-3 col-md-4 col-sm-6">
                                <label for="formGroup" class="form-label">Número de Celular: *</label>
                                <input type="text" class="form-control" id="tel_celular" name="tel_celular"
                                    placeholder="(xx) x xxxx-xxxx  Apenas números" required
                                    value="{{ old('tel_celular', $associado->contato?->tel_celular) }}">
                                <div class="invalid-feedback">
                                    Insira um número de celular válido.
                                </div>
                            </div>
                            <div class="mb-3 col-md-4 col-sm-6">
                                <label for="formGroup" class="form-label">Número Residencial:</label>
                                <input type="text" class="form-control" id="tel_residencial" name="tel_residencial"
                                    placeholder="(xx) x xxxx-xxxx  Apenas números"
                                    value="{{ old('tel_residencial', $associado->contato?->tel_residencial) }}">
                            </div>
                            <div class="mb-3 col-md-4 col-sm-6">
                                <label for="formGroup" class="form-label">Número de Trabalho:</label>
                                <input type="text" class="form-control" id="tel_trabalho" name="tel_trabalho"
                                    placeholder="(xx) x xxxx-xxxx  Apenas números"
                                    value="{{ old('tel_trabalho', $associado->contato?->tel_trabalho) }}">
                            </div>
                            <div class="mb-3 col-md-12 col-sm-6">
                                <label for="formGroup" class="form-label">E-mail: *</label>
                                <input type="email" class="form-control" id="email" name="email"
                                    placeholder="exemplo@email.com" required
                                    value="{{ old('email', $associado->contato?->email) }}">
                                <div class="invalid-feedback">
                                    Insira seu e-mail.
                                </div>
                            </div>
                        </div>

                        {{-- Dados Bancários --}}
                        <div class="container row border-bottom border-primary mt-3 m-1">
                            <h2>Dados Bancários</h2>
                            <div class="mb-3 col-md-4 col-sm-6">
                                <label for="formGroup" class="form-label">Código:</label>
                                <input type="number" class="form-control" id="codigo" name="codigo"
                                    placeholder="Insira o código do banco"
                                    value="{{ old('codigo', $associado->dadosBancarios?->codigo) }}">
                            </div>
                            <div class="mb-3 col-md-4 col-sm-6">
                                <label for="formGroup" class="form-label">Agência:</label>
                                <input type="number" class="form-control" id="agencia" name="agencia"
                                    placeholder="Insira o número da agência"
                                    value="{{ old('agencia', $associado->dadosBancarios?->agencia) }}">
                            </div>
                            <div class="mb-3 col-md-4 col-sm-6">
                                <label for="formGroup" class="form-label">Banco:</label>
                                <input type="text" class="form-control" id="banco" name="banco"
                                    placeholder="Insira o nome do banco"
                                    value="{{ old('banco', $associado->dadosBancarios?->banco) }}">
                            </div>
                            <div class="mb-3 col-md-4 col-sm-6">
                                <label for="formGroup" class="form-label">Conta:</label>
                                <input type="number" class="form-control" id="conta" name="conta"
                                    placeholder="Insira o número da conta"
                                    value="{{ old('conta', $associado->dadosBancarios?->conta) }}">
                            </div>
                            <div class="mb-3 col-md-4 col-sm-6">
                                <label for="formGroup" class="form-label">Operação:</label>
                                <input type="number" class="form-control" id="operacao" name="operacao"
                                    placeholder="Insira o número da operação"
                                    value="{{ old('operacao', $associado->dadosBancarios?->operacao) }}">
                            </div>
                            <div class="mb-3 col-md-4 col-sm-6">
                                <label for="formGroup" class="form-label">Tipo:</label>
                                <input type="text" class="form-control" id="tipo" name="tipo"
                                    placeholder="Insira o tipo da conta"
                                    value="{{ old('tipo', $associado->dadosBancarios?->tipo) }}">
                            </div>
                        </div>

                        {{-- Dados dos Militares --}}
                        <div class="container row border-bottom border-primary mt-3 m-1">
                            <h2>Dados do Militar</h2>
                            <div class="mb-3 col-md-4 col-sm-6">
                                <label for="formGroup" class="form-label">Posto/Graduação:</label>
                                <select class="form-select " name="graduacao" id="graduacao">
                                    <option selected value="">Selecione</option>
                                    <option value="civil"
                                        {{ old('civil', $associado->graduacao) == 'civil' ? 'selected' : '' }}>
                                        Civil</option>
                                    <option value="pensionista"
                                        {{ old('pensionista', $associado->graduacao) == 'pensionista' ? 'selected' : '' }}>
                                        Pensionista</option>
                                    <option value="soldado"
                                        {{ old('soldado', $associado->graduacao) == 'soldado' ? 'selected' : '' }}>Soldado
                                    </option>
                                    <option value="cabo"
                                        {{ old('cabo', $associado->graduacao) == 'cabo' ? 'selected' : '' }}>
                                        Cabo</option>
                                    <option value="3_sargento"
                                        {{ old('3_sargento', $associado->graduacao) == '3_sargento' ? 'selected' : '' }}>
                                        3°
                                        Sargento</option>
                                    <option value="2_sargento"
                                        {{ old('2_sargento', $associado->graduacao) == '2_sargento' ? 'selected' : '' }}>
                                        2°
                                        Sargento</option>
                                    <option value="1_sargento"
                                        {{ old('1_sargento', $associado->graduacao) == '1_sargento' ? 'selected' : '' }}>
                                        1°
                                        Sargento</option>
                                    <option value="subtenente"
                                        {{ old('subtenente', $associado->graduacao) == 'subtenente' ? 'selected' : '' }}>
                                        Subtenente
                                    </option>
                                    <option value="asp"
                                        {{ old('asp', $associado->graduacao) == 'asp' ? 'selected' : '' }}>
                                        Aspirante
                                    </option>
                                    <option value="2_tenente"
                                        {{ old('2_tenente', $associado->graduacao) == '2_tenente' ? 'selected' : '' }}>
                                        2º Tenente
                                    </option>
                                    <option value="1_tenente"
                                        {{ old('1_tenente', $associado->graduacao) == '1_tenente' ? 'selected' : '' }}>
                                        1º Tenente
                                    </option>
                                    <option value="capitao"
                                        {{ old('capitao', $associado->graduacao) == 'capitao' ? 'selected' : '' }}>
                                        Capitão
                                    </option>
                                    <option value="major"
                                        {{ old('major', $associado->graduacao) == 'major' ? 'selected' : '' }}>
                                        Major
                                    </option>
                                    <option value="ten_cel"
                                        {{ old('ten_cel', $associado->graduacao) == 'ten_cel' ? 'selected' : '' }}>
                                        Tenente Coronel
                                    </option>
                                    <option value="coronel"
                                        {{ old('coronel', $associado->graduacao) == 'coronel' ? 'selected' : '' }}>
                                        Coronel
                                    </option>

                                </select>
                            </div>
                            <div class="mb-3 col-md-4 col-sm-6">
                                <label for="formGroup" class="form-label">Nome de Guerra:</label>
                                <input type="text" class="form-control" id="nome_guerra" name="nome_guerra"
                                    placeholder="Insira o nome de guerra"
                                    value="{{ old('nome_guerra', $associado->nome_guerra) }}">
                            </div>
                            <div class="mb-3 col-md-4 col-sm-6">
                                <label for="formGroup" class="form-label">Número de praça:</label>
                                <input type="text" class="form-control" id="nmr_praca" name="nmr_praca"
                                    placeholder="Insira o número de praça"
                                    value="{{ old('nmr_praca', $associado->nmr_praca) }}">
                            </div>
                            <div class="mb-3 col-md-4 col-sm-6">
                                <label for="formGroup" class="form-label">Matricula:</label>
                                <input type="text" class="form-control" id="matricula" name="matricula"
                                    placeholder="Insira a matrícula"
                                    value="{{ old('matricula', $associado->matricula) }}">
                            </div>
                            <div class="mb-3 col-md-4 col-sm-6">
                                <label for="formGroup" class="form-label">OPM:</label>
                                <select class="form-select " name="opm" id="opm">
                                    <option selected value="">Selecione</option>
                                    @foreach ($opms as $opm)
                                        <option value="{{ $opm->nome }}"
                                            {{ old('opm', $associado->opm) == $opm->nome ? 'selected' : '' }}>
                                            {{ $opm->nome }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            @if ($associado->id && isset($regionais) && auth()->user()?->veTodasRegionais())
                                <div class="mb-3 col-md-4 col-sm-6">
                                    <label for="regional_id" class="form-label">Regional:</label>
                                    <select class="form-select" name="regional_id" id="regional_id">
                                        <option value="">Sem regional</option>
                                        @foreach ($regionais as $regional)
                                            <option value="{{ $regional->id }}"
                                                {{ (string) old('regional_id', $associado->regional_id) === (string) $regional->id ? 'selected' : '' }}>
                                                {{ $regional->nome }}{{ $regional->ativo ? '' : ' (inativa)' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            {{-- Categoria (Estatuto): só na edição pela secretaria; o cadastro público não mostra --}}
                            @if ($associado->id && isset($regionais))
                                <div class="mb-3 col-md-4 col-sm-6">
                                    <label for="categoria" class="form-label">Categoria:</label>
                                    <select class="form-select" name="categoria" id="categoria">
                                        @foreach (\App\Support\Opcoes::de('categoria_associado') as $valor => $nome)
                                            <option value="{{ $valor }}" @selected(old('categoria', $associado->categoria ?? 'efetivo') === $valor)>{{ $nome }}</option>
                                        @endforeach
                                    </select>
                                    <div class="form-text">Só efetivos e viúvas(os) efetivas(os) votam nas eleições.</div>
                                </div>
                            @endif
                        </div>

                        {{-- Dependentes e Observações --}}
                        <div class="container row border-bottom border-primary mt-3 m-1">
                            <h2>Dependentes</h2>
                            <label for="formGroup" class="form-label">Insira os nomes dos dependentes:</label>
                            <textarea name="dependentes" id="dependentes" cols="30" rows="5" maxlength="200"
                                placeholder="Nome, CPF, Grau de parentesco...">{{ old('dependentes', $associado->dependentes) }}</textarea>

                        </div>

                        {{-- Observações --}}
                        <div class="container row border-bottom border-primary mt-3 m-1">
                            <h2>Observações</h2>
                            <label for="formGroup" class="form-label">Insira as observações:</label>
                            <textarea name="obs" id="obs" cols="30" rows="5" maxlength="200" place>{{ old('obs', $associado->obs) }}</textarea>

                        </div>

                        {{-- Foto associado --}}
                        @if (!$associado->exists)
                            <div class="container row border-bottom border-primary mt-3 m-1">
                                <h2>Foto perfil 3x4</h2>
                                <label for="formGroup" class="form-label">Foto de perfil:</label>
                                <input type="file" class="form-control mt-3" id="img" name="picture_profile" accept="image/*" data-redimensionar-foto>
                                <div id="preview-container" class="mt-3"></div>
                            </div>
                        @endif

                        @include('associado.components.como-nos-encontrou')




                        <div class="container border-bottom border-primary mt-3 text-end">
                            <input type="submit" class="btn btn-primary mb-3" id="submitBtn"
                                value="{{ $associado->id ? 'Salvar alterações' : 'Cadastrar' }}">
                        </div>


                    </form>
                </fieldset>
                <div class="container row mt-3 justify-content-end">

                    @hasanyrole('presidente|admin|moderador')

                        @if ($associado->id)
                            <div class="d-flex gap-2 justify-content-end">

                                <form action="{{ route('associado.reset.password', $associado->id) }}" method="POST">
                                    @csrf

                                    <button class="btn btn-warning" style="display: inline;"
                                        onclick="return confirm('Resetar senha para o CPF({{ $associado->cpf }})?')">
                                        Resetar senha
                                    </button>

                                </form>

                                <form action="{{ route('associado.destroy', $associado->id) }}" method="POST"
                                    onsubmit="return confirm('Tem certeza que deseja excluir este associado? {{ $associado->nome }}');">
                                    @csrf
                                    @method('DELETE')

                                    <button type="submit" class="btn btn-danger">Excluir Associado</button>
                                    <button type="button" id="enableEdit" class="btn btn-warning">Habilitar Edição</button>

                                </form>

                            </div>
                        @endif

                    @endhasanyrole

                </div>

                @if ($associado->id && isset($regionais))
                    @include('associado._plano')
                @endif

            </div>
        </div>


    </div>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const input = document.getElementById('img');
                const container = document.getElementById('preview-container');

                if (!input || !container) return;

                input.addEventListener('change', function(event) {
                    container.innerHTML = '';

                    const file = event.target.files[0];

                    if (!file) return;

                    // ✅ Valida se é imagem
                    if (!file.type.startsWith('image/')) {
                        alert('Selecione apenas imagens');
                        input.value = '';
                        return;
                    }

                    const url = URL.createObjectURL(file);

                    const img = document.createElement('img');
                    img.src = url;

                    // 🔥 estilo 3x4 (proporção)
                    img.style.width = '120px';
                    img.style.height = '160px';
                    img.style.objectFit = 'cover';
                    img.classList.add('border', 'rounded');

                    img.onload = () => URL.revokeObjectURL(url);

                    container.appendChild(img);
                });
            });
        </script>

        <script src="{{ asset('js/redimensionar-foto.js') }}"></script>

        <script src="{{ asset('js/form-edit.js') }}"></script>

        <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

        <!-- Carrega o plugin de máscara -->
        <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.mask/1.14.16/jquery.mask.min.js"></script>

        <!-- Aplica as máscaras -->
        <script>
            $(document).ready(function() {
                $('#cpf').mask('000.000.000-00');
                $('#tel_celular').mask('(00) 00000-0000');
                $('#tel_residencial').mask('(00) 00000-0000');
                $('#tel_trabalho').mask('(00) 00000-0000');
            });
        </script>

        {{-- validation --}}
        <script>
            (() => {
                'use strict'

                const forms = document.querySelectorAll('.needs-validation')

                Array.from(forms).forEach(form => {
                    form.addEventListener('submit', event => {
                        if (!form.checkValidity()) {
                            event.preventDefault()
                            event.stopPropagation()
                        }

                        form.classList.add('was-validated')
                    }, false)
                })
            })();
        </script>

        <script>
            document.getElementById('myForm').addEventListener('submit', function(e) {
                e.preventDefault();

                const firstInvalid = this.querySelector(':invalid');

                if (firstInvalid) {
                    firstInvalid.focus();
                    firstInvalid.classList.add('is-invalid');
                    return;
                }

                this.submit();
            });
        </script>
    @endpush

@endsection
