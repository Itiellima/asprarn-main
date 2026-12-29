<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * Cadastro e edição de empresa conveniada (na edição, o CNPJ único ignora a própria empresa).
 * Sem authorize(): quem barra é o grupo de rotas role:admin|moderador (routes/web/admin.php).
 */
class EmpresaRequest extends RequestComMascara
{
    protected array $camposComMascara = ['cnpj', 'cpf', 'telefone', 'telefone_2'];

    public const CAMPOS = [
        'nome', 'cnpj', 'cpf', 'registro_conselho', 'registro_numero', 'registro_uf', 'endereco', 'telefone', 'telefone_2', 'email', 'email_2', 'tipo_convenio',
        'horario_trabalho', 'data_inicio_contrato', 'data_fim_contrato', 'funcionarios', 'observacoes',
    ];

    public function rules(): array
    {
        return [
            'nome' => ['required', 'string', 'max:255'],
            // Empresa com CNPJ ou profissional autônomo com CPF (ex.: psicóloga que atende pela ASPRA)
            'tipo_documento' => ['nullable', 'in:cnpj,cpf'],
            'registro_conselho' => ['nullable', 'string', 'max:20', 'required_with:registro_numero'],
            'registro_numero' => ['nullable', 'string', 'max:30', 'required_with:registro_conselho'],
            'registro_uf' => ['nullable', 'string', 'size:2', 'alpha'],
            'cnpj' => ['exclude_if:tipo_documento,cpf', 'required', 'digits:14', Rule::unique('empresas', 'cnpj')->ignore($this->route('id'))],
            'cpf' => ['exclude_unless:tipo_documento,cpf', 'required', 'digits:11', Rule::unique('empresas', 'cpf')->ignore($this->route('id')),
                fn ($a, $v, $falha) => \App\Helpers\CpfHelper::validar($v) ? null : $falha('O CPF informado não é válido.')],
        ];
    }

    /** Guarda só o documento escolhido (o outro fica vazio) */
    public function dadosEmpresa(): array
    {
        $d = $this->only(self::CAMPOS);
        $d['registro_conselho'] = !empty($d['registro_conselho']) ? mb_strtoupper(trim($d['registro_conselho'])) : null;
        $d['registro_uf'] = !empty($d['registro_uf']) ? mb_strtoupper($d['registro_uf']) : null;
        if ($this->input('tipo_documento') === 'cpf') {
            $d['cnpj'] = null;
        } else {
            $d['cpf'] = null;
        }

        return $d;
    }

    public function messages(): array
    {
        return [
            'cnpj.required' => 'Informe o CNPJ.',
            'cnpj.digits' => 'O CNPJ deve conter exatamente 14 dígitos numéricos.',
            'cnpj.unique' => 'Já existe uma empresa com esse CNPJ cadastrado.',
            'cpf.required' => 'Informe o CPF do profissional.',
            'cpf.digits' => 'O CPF deve ter 11 dígitos.',
            'cpf.unique' => 'Já existe um conveniado com esse CPF.',
            'registro_conselho.required_with' => 'Escolha o conselho do registro profissional.',
            'registro_numero.required_with' => 'Informe o número do registro profissional.',
        ];
    }
}
