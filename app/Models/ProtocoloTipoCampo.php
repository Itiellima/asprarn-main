<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Campo a mais de um tipo de processo (ex.: "Nº do BO", "Data da ocorrência"), cadastrável sem programação */
class ProtocoloTipoCampo extends Model
{
    protected $table = 'protocolo_tipo_campos';

    protected $fillable = ['tipo_id', 'rotulo', 'formato', 'opcoes', 'obrigatorio', 'associado_preenche', 'ativo', 'ordem'];

    protected $casts = ['obrigatorio' => 'boolean', 'associado_preenche' => 'boolean', 'ativo' => 'boolean'];

    public const FORMATOS = [
        'texto' => 'Texto curto', 'texto_longo' => 'Texto longo', 'numero' => 'Número', 'valor' => 'Valor em R$',
        'data' => 'Data', 'lista' => 'Lista de opções', 'sim_nao' => 'Sim ou não',
    ];

    public function listaOpcoes(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $this->opcoes))));
    }

    /** Regra de validação do valor enviado */
    public function regra(): array
    {
        $r = [$this->obrigatorio ? 'required' : 'nullable'];

        return array_merge($r, match ($this->formato) {
            'numero' => ['numeric'],
            'valor' => ['regex:/^\d{1,3}(\.?\d{3})*(,\d{1,2})?$|^\d+([.,]\d{1,2})?$/'],
            'data' => ['date'],
            'lista' => [\Illuminate\Validation\Rule::in($this->listaOpcoes())],
            'sim_nao' => ['in:sim,nao'],
            'texto_longo' => ['string', 'max:5000'],
            default => ['string', 'max:500'],
        });
    }

    /** Valor como aparece para quem lê */
    public function mostrar(?string $valor): string
    {
        if ($valor === null || $valor === '') {
            return '—';
        }

        return match ($this->formato) {
            'data' => \Illuminate\Support\Carbon::parse($valor)->format('d/m/Y'),
            'sim_nao' => $valor === 'sim' ? 'Sim' : 'Não',
            'valor' => 'R$ ' . $valor,
            default => $valor,
        };
    }
}
