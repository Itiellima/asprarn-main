<?php

namespace App\Http\Requests;

use App\Models\Atendimento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Marcação de atendimento. O associado precisa estar cadastrado; o dependente é digitado
 * (o cadastro do associado não tem lista de dependentes).
 * Sem authorize(): quem barra é o grupo role:admin|moderador (routes/web/admin.php).
 */
class AtendimentoRequest extends FormRequest
{
    public const CAMPOS = [
        'associado_id', 'dependente_nome', 'dependente_parentesco', 'advogado_id',
        'data_hora', 'modalidade', 'local', 'link', 'assunto',
    ];

    protected function prepareForValidation(): void
    {
        $paraDependente = $this->input('para') === 'dependente';
        $online = $this->input('modalidade') === Atendimento::ONLINE;

        $this->merge([
            // Campos que não se aplicam ficam vazios, em vez de guardar o que sobrou no formulário
            'dependente_nome' => $paraDependente ? $this->input('dependente_nome') : null,
            'dependente_parentesco' => $paraDependente ? $this->input('dependente_parentesco') : null,
            'local' => $online ? null : (trim((string) $this->input('local')) ?: 'Sede'),
            'link' => $online ? $this->input('link') : null,
        ]);
    }

    public function rules(): array
    {
        return [
            'associado_id' => ['required', 'integer', 'exists:associados,id'],
            'para' => ['required', Rule::in(['associado', 'dependente'])],
            'dependente_nome' => ['nullable', 'required_if:para,dependente', 'string', 'max:255'],
            'dependente_parentesco' => ['nullable', 'string', 'max:50'],
            'advogado_id' => ['required', 'integer', Rule::exists('advogados', 'id')->where('ativo', true)],
            'data_hora' => ['required', 'date', 'after:now'],
            'modalidade' => ['required', Rule::in(array_keys(Atendimento::MODALIDADES))],
            'local' => ['nullable', 'string', 'max:255'],
            'link' => ['nullable', 'url', 'max:500'],
            'assunto' => ['required', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'associado_id.required' => 'Escolha o associado.',
            'dependente_nome.required_if' => 'Informe o nome do dependente.',
            'advogado_id.required' => 'Escolha o advogado.',
            'advogado_id.exists' => 'Escolha um advogado ativo.',
            'data_hora.required' => 'Informe a data e a hora.',
            'data_hora.after' => 'A data e a hora precisam ser no futuro.',
            'link.url' => 'Informe um link válido, começando com https://',
            'assunto.required' => 'Informe o assunto.',
        ];
    }
}
