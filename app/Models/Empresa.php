<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

class Empresa extends Model
{
    use Auditavel;

    //

    protected $fillable = [
        'nome',
        'cnpj',
        'cpf',
        'registro_conselho',
        'registro_numero',
        'registro_uf',
        'endereco',
        'telefone',
        'telefone_2',
        'email',
        'email_2',
        'tipo_convenio',
        'horario_trabalho',
        'data_inicio_contrato',
        'data_fim_contrato',
        'funcionarios',
        'observacoes'
    ];

    /** Serviços do convênio (consultas, exames, academia...) */
    public function servicosConvenio()
    {
        return $this->hasMany(ConvenioServico::class, 'empresa_id');
    }

    public function usuarios()
    {
        return $this->hasMany(User::class, 'empresa_id');
    }

    public function files()
    {
        return $this->morphMany(File::class, 'fileable');
    }
    

    /** "CNPJ 00.000.000/0000-00" ou "CPF ***.123.456-**" (profissional autônomo) */
    public function documento(): string
    {
        if ($this->cpf) {
            return 'CPF ' . \App\Helpers\CpfHelper::mascarar($this->cpf) . ' (autônomo)';
        }
        $c = preg_replace('/\D/', '', (string) $this->cnpj);

        return strlen($c) === 14 ? 'CNPJ ' . substr($c, 0, 2) . '.' . substr($c, 2, 3) . '.' . substr($c, 5, 3) . '/' . substr($c, 8, 4) . '-' . substr($c, 12) : ($this->cnpj ? 'CNPJ ' . $this->cnpj : '—');
    }

    /** "CRP/RN 12345", "OAB/RN 18.314" ou null */
    public function registroProfissional(): ?string
    {
        if (!$this->registro_conselho || !$this->registro_numero) {
            return null;
        }

        return $this->registro_conselho . ($this->registro_uf ? '/' . $this->registro_uf : '') . ' ' . $this->registro_numero;
    }
}
