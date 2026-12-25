<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Declaração ou documento que o associado pode pedir pela Minha Página (configurável) */
class DocumentoAssociadoTipo extends Model
{
    protected $table = 'documentos_associado_tipos';

    protected $guarded = ['id'];

    protected $casts = ['disponivel' => 'boolean', 'exige_autorizacao' => 'boolean', 'do_sistema' => 'boolean'];

    /** Campos que o sistema troca no texto do modelo pelos dados do associado */
    public const CAMPOS = [
        '[NOME]' => 'nome do associado', '[CPF]' => 'CPF', '[RG]' => 'RG e órgão expedidor', '[MATRICULA]' => 'matrícula',
        '[GRADUACAO]' => 'graduação', '[NOME_GUERRA]' => 'nome de guerra', '[SITUACAO_MILITAR]' => 'situação militar',
        '[DATA_FILIACAO]' => 'data de filiação', '[REGIONAL]' => 'regional', '[ENDERECO]' => 'endereço',
        '[FINALIDADE]' => 'finalidade informada no pedido', '[DATA]' => 'data de hoje (dd/mm/aaaa)', '[DATA_EXTENSO]' => 'Natal/RN, dia de mês de ano',
    ];

    public function pedidos()
    {
        return $this->hasMany(DocumentoAssociadoPedido::class, 'tipo_id');
    }

    public function funcao()
    {
        return $this->belongsTo(DiretoriaFuncao::class, 'diretoria_funcao_id');
    }

    public function responsavel()
    {
        return $this->belongsTo(User::class, 'responsavel_user_id');
    }

    public function quemAutoriza(): string
    {
        $extra = $this->funcao?->nome ?? $this->responsavel?->name;

        return 'Presidência' . ($extra ? " ou {$extra}" : '');
    }
}
