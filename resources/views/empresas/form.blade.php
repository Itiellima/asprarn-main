<div class="container">
    <div class="col-md-12">
        <h2>{{ $empresa->id ? 'Editar Empresa' : 'Cadastrar Empresa' }}</h2>
    </div>

    <form action="{{ $empresa->id ? route('empresas.update', $empresa->id) : route('empresas.store') }}"
        method="POST">
        @csrf

        @if ($empresa->id)
            @method('PUT')
        @endif

        <div class="row">

            <div class="col-md-6 col-sm-12 mb-3">
                <label for="nome">Nome da Empresa:</label>
                <input type="text" class="form-control" id="nome" name="nome"
                    placeholder="Insira o nome da empresa"
                    value="{{ old('nome', $empresa->nome) }}" required>
            </div>

            @php $tipoDoc = old('tipo_documento', $empresa->cpf ? 'cpf' : 'cnpj'); @endphp
            <div class="col-md-6 col-sm-12 mb-3">
                <label class="d-block">É empresa ou profissional autônomo?</label>
                <label class="me-3"><input type="radio" name="tipo_documento" value="cnpj" @checked($tipoDoc === 'cnpj') onchange="trocarDocumento()"> Empresa (CNPJ)</label>
                <label><input type="radio" name="tipo_documento" value="cpf" @checked($tipoDoc === 'cpf') onchange="trocarDocumento()"> Profissional autônomo (CPF)</label>
                <div id="campo-cnpj" class="mt-1" @if ($tipoDoc === 'cpf') hidden @endif>
                    <input type="text" class="form-control" id="cnpj" name="cnpj" placeholder="CNPJ: 00.000.000/0000-00" value="{{ old('cnpj', $empresa->cnpj) }}">
                </div>
                <div id="campo-cpf" class="mt-1" @if ($tipoDoc !== 'cpf') hidden @endif>
                    <input type="text" class="form-control" id="cpf" name="cpf" placeholder="CPF: 000.000.000-00" value="{{ old('cpf', $empresa->cpf) }}">
                    <small class="text-muted">Ex.: psicóloga que atende os associados como autônoma.</small>
                </div>
            </div>

            <div class="col-md-6 col-sm-12 mb-3">
                <label class="d-block">Registro profissional (opcional)</label>
                <div class="d-flex gap-2">
                    <input list="conselhos" class="form-control" name="registro_conselho" maxlength="20" style="max-width:130px" placeholder="Conselho" value="{{ old('registro_conselho', $empresa->registro_conselho) }}">
                    <datalist id="conselhos">@foreach (['CRP', 'CRM', 'CRO', 'OAB', 'CREFITO', 'CRN', 'COREN', 'CRFa', 'CREF', 'CRESS', 'CRF', 'CRMV', 'CRC', 'CREA'] as $cs)<option value="{{ $cs }}">@endforeach</datalist>
                    <input class="form-control" name="registro_numero" maxlength="30" placeholder="Número (ex.: 17/12345)" value="{{ old('registro_numero', $empresa->registro_numero) }}">
                    <input class="form-control text-uppercase" name="registro_uf" maxlength="2" style="max-width:70px" placeholder="UF" value="{{ old('registro_uf', $empresa->registro_uf ?? 'RN') }}">
                </div>
                <small class="text-muted">Ex.: CRP (psicologia), CRM (medicina), CRO (odontologia), OAB (advocacia). Aparece para o associado no convênio.</small>
            </div>

            <div class="col-md-12 col-sm-12 mb-3">
                <label for="endereco">Endereço:</label>
                <input type="text" class="form-control" id="endereco" name="endereco"
                    placeholder="Insira o endereço da empresa"
                    value="{{ old('endereco', $empresa->endereco) }}">
            </div>

            <div class="col-md-6 col-sm-12 mb-3">
                <label for="telefone">Telefone:</label>
                <input type="text" class="form-control" id="telefone" name="telefone"
                    placeholder="(00) 00000-0000"
                    value="{{ old('telefone', $empresa->telefone) }}">
            </div>

            <div class="col-md-6 col-sm-12 mb-3">
                <label for="telefone_2">Telefone 2:</label>
                <input type="text" class="form-control" id="telefone_2" name="telefone_2"
                    placeholder="(00) 00000-0000"
                    value="{{ old('telefone_2', $empresa->telefone_2) }}">
            </div>

            <div class="col-md-6 col-sm-12 mb-3">
                <label for="email">Email:</label>
                <input type="email" class="form-control" id="email" name="email"
                    placeholder="Insira o email"
                    value="{{ old('email', $empresa->email) }}">
            </div>

            <div class="col-md-6 col-sm-12 mb-3">
                <label for="email_2">Email 2:</label>
                <input type="email" class="form-control" id="email_2" name="email_2"
                    placeholder="Insira o segundo email"
                    value="{{ old('email_2', $empresa->email_2) }}">
            </div>

            <div class="col-md-6 col-sm-12 mb-3">
                <label for="tipo_convenio">Tipo de Convênio:</label>
                <input type="text" class="form-control" id="tipo_convenio" name="tipo_convenio"
                    placeholder="Ex: Desconto, parceria, serviço"
                    value="{{ old('tipo_convenio', $empresa->tipo_convenio) }}">
            </div>

            <div class="col-md-6 col-sm-12 mb-3">
                <label for="horario_trabalho">Horário de Trabalho:</label>
                <input type="text" class="form-control" id="horario_trabalho" name="horario_trabalho"
                    placeholder="Ex: 08:00 às 18:00"
                    value="{{ old('horario_trabalho', $empresa->horario_trabalho) }}">
            </div>

            <div class="col-md-6 col-sm-12 mb-3">
                <label for="data_inicio_contrato">Data Início do Contrato:</label>
                <input type="date" class="form-control" id="data_inicio_contrato" name="data_inicio_contrato"
                    value="{{ old('data_inicio_contrato', $empresa->data_inicio_contrato) }}">
            </div>

            <div class="col-md-6 col-sm-12 mb-3">
                <label for="data_fim_contrato">Data Fim do Contrato:</label>
                <input type="date" class="form-control" id="data_fim_contrato" name="data_fim_contrato"
                    value="{{ old('data_fim_contrato', $empresa->data_fim_contrato) }}">
            </div>

            <div class="col-md-6 col-sm-12 mb-3">
                <label for="funcionarios">Quantidade de Funcionários:</label>
                <input type="number" class="form-control" id="funcionarios" name="funcionarios"
                    placeholder="Número de funcionários"
                    value="{{ old('funcionarios', $empresa->funcionarios) }}">
            </div>

            <div class="col-md-12 col-sm-12 mb-3">
                <label for="observacoes">Observações:</label>
                <textarea class="form-control" id="observacoes" name="observacoes">{{ old('observacoes', $empresa->observacoes) }}</textarea>
            </div>

        </div>

        <button type="submit" class="btn btn-primary">Salvar</button>
    </form>
</div>


@push('scripts')
<script>
    function trocarDocumento() {
        const cpf = document.querySelector('input[name=tipo_documento][value=cpf]').checked;
        document.getElementById('campo-cpf').hidden = !cpf; document.getElementById('campo-cnpj').hidden = cpf;
    }
</script>

<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.mask/1.14.16/jquery.mask.min.js"></script>

<script>
    $(document).ready(function() {

        $('#cnpj').mask('00.000.000/0000-00');
        $('#cpf').mask('000.000.000-00');

        $('#telefone').mask('(00) 00000-0000');

        $('#telefone_2').mask('(00) 00000-0000');

    });
</script>

@endpush