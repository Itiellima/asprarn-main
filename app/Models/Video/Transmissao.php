<?php

namespace App\Models\Video;

use Illuminate\Database\Eloquent\Model;

class Transmissao extends Model
{
    protected $table = 'transmissoes';

    protected $guarded = ['id'];

    protected $casts = ['inicio_previsto' => 'datetime', 'lista_presenca' => 'boolean'];

    public const TIPOS = ['assembleia' => 'Assembleia', 'reuniao' => 'Reunião', 'movimento' => 'Movimento / ato', 'outro' => 'Outro'];

    public const STATUS = ['agendada' => ['Agendada', 'secondary'], 'ao_vivo' => ['Ao vivo', 'danger'], 'encerrada' => ['Encerrada', 'dark'], 'cancelada' => ['Cancelada', 'light']];

    public function presencas()
    {
        return $this->hasMany(Presenca::class, 'transmissao_id');
    }

    /**
     * Endereço para mostrar dentro do sistema. YouTube vira o player "sem cookies" (que ajusta a qualidade
     * sozinho conforme a internet de quem assiste); outra plataforma abre pelo próprio link.
     */
    public static function embed(?string $url): ?string
    {
        if (!$url) {
            return null;
        }
        if (preg_match('~(?:youtube\.com/(?:watch\?v=|live/|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $m)) {
            return 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?rel=0&modestbranding=1';
        }

        return null;
    }

    public function linkAtual(): ?string
    {
        return $this->status === 'encerrada' ? ($this->link_gravacao ?: $this->link_ao_vivo) : $this->link_ao_vivo;
    }
}
