<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Criação e edição de eleição (só em rascunho; o controller confere o status).
 * Sem authorize(): quem barra é o grupo role:admin (routes/web/diretoria.php).
 */
class EleicaoRequest extends FormRequest
{
    public const CAMPOS = ['titulo', 'cargo', 'descricao', 'inicio', 'fim'];

    public function rules(): array
    {
        return [
            'titulo' => ['required', 'string', 'max:255'],
            'cargo' => ['required', 'string', 'max:100'],
            'descricao' => ['nullable', 'string', 'max:2000'],
            'inicio' => ['required', 'date'],
            'fim' => ['required', 'date', 'after:inicio', 'after:now'],
            'situacoes' => ['required', 'array', 'min:1'],
            'situacoes.*' => ['integer', 'exists:situacoes,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'titulo.required' => 'Informe o título da eleição.',
            'cargo.required' => 'Informe o cargo em disputa.',
            'inicio.required' => 'Informe o início da votação.',
            'fim.required' => 'Informe o fim da votação.',
            'fim.after' => 'O fim da votação precisa ser depois do início e de agora.',
            'situacoes.required' => 'Marque pelo menos uma situação que pode votar.',
            'situacoes.*.exists' => 'Situação inválida.',
        ];
    }
}
