<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RemarcarAtendimentoRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'advogado_id' => ['required', 'integer', Rule::exists('advogados', 'id')->where('ativo', true)],
            'data_hora' => ['required', 'date', 'after:now'],
        ];
    }

    public function messages(): array
    {
        return [
            'advogado_id.exists' => 'Escolha um advogado ativo.',
            'data_hora.required' => 'Informe a nova data e hora.',
            'data_hora.after' => 'A nova data e hora precisam ser no futuro.',
        ];
    }
}
