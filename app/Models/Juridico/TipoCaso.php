<?php

namespace App\Models\Juridico;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

class TipoCaso extends Model
{
    use Auditavel;

    protected $table = 'jur_tipos_caso';

    protected $guarded = ['id'];

    protected $casts = ['perguntas' => 'array', 'documentos_exigidos' => 'array', 'ativo' => 'boolean'];

    public const CATEGORIAS = [
        'coletiva' => 'Ação coletiva',
        'execucao' => 'Execução individual de ação coletiva',
        'individual' => 'Ação individual',
        'administrativa' => 'Defesa administrativa ou disciplinar',
        'consultiva' => 'Consulta ou parecer',
    ];

    public const TIPOS_PERGUNTA = ['texto' => 'Texto', 'sim_nao' => 'Sim ou não', 'data' => 'Data', 'opcoes' => 'Escolha entre opções'];

    public function descricaoAuditoria(): string
    {
        return "Tipo de caso {$this->nome}";
    }
}
