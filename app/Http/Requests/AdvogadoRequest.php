<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Cadastro de advogado: só o nome é obrigatório.
 * Sem authorize(): quem barra é o grupo role:admin|moderador (routes/web/admin.php).
 */
class AdvogadoRequest extends FormRequest
{
    public const CAMPOS = ['nome', 'oab', 'telefone', 'email', 'ativo'];

    protected function prepareForValidation(): void
    {
        // Checkbox desmarcado não é enviado: sem ele, o advogado fica inativo
        $this->merge(['ativo' => $this->boolean('ativo')]);
    }

    public function rules(): array
    {
        return [
            'nome' => ['required', 'string', 'max:255'],
            'oab' => ['nullable', 'string', 'max:30'],
            'telefone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'ativo' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'nome.required' => 'Informe o nome do advogado.',
            'email.email' => 'Informe um e-mail válido.',
        ];
    }
}
