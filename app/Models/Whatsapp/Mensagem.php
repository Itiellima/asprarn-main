<?php

namespace App\Models\Whatsapp;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Mensagem extends Model
{
    protected $table = 'wpp_mensagens';

    protected $guarded = ['id'];

    protected $casts = ['enviada_em' => 'datetime', 'arquivo_guardado_em' => 'datetime', 'arquivo_removido_em' => 'datetime'];

    public function conversa(): BelongsTo
    {
        return $this->belongsTo(Conversa::class, 'conversa_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function temArquivo(): bool
    {
        return $this->arquivo_tipo !== null; // continua verdadeiro depois da limpeza por prazo
    }

    /** Como a mensagem aparece onde só cabe texto (ex.: contexto da IA). O conteúdo do arquivo não vai junto */
    public function emTexto(): string
    {
        $arquivo = match (true) {
            $this->temArquivo() => '[' . (['imagem' => 'foto', 'audio' => 'áudio'][$this->arquivo_tipo] ?? 'documento') . '] ',
            (bool) $this->arquivo_aviso => '[arquivo] ',
            default => '',
        };

        return trim($arquivo . $this->texto);
    }
}
