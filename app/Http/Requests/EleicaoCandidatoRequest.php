<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Cadastro de candidato: nome e foto opcional (vai para o bucket de mídia) */
class EleicaoCandidatoRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'nome' => ['required', 'string', 'max:255'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'nome.required' => 'Informe o nome do candidato.',
            'foto.image' => 'A foto precisa ser uma imagem.',
            'foto.mimes' => 'A foto precisa ser JPG, PNG ou WEBP.',
            'foto.max' => 'A foto pode ter no máximo 2 MB.',
        ];
    }
}
