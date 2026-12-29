<?php

namespace App\Services\Whatsapp;

use App\Models\Whatsapp\Configuracao;
use App\Models\Whatsapp\Mensagem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Arquivos trocados no atendimento por WhatsApp: fotos, documentos e áudios.
 * Ficam no disco privado e só abrem para quem pode ver a conversa. O tipo é conferido pelo conteúdo, não pelo nome.
 * Depois do prazo (contado do encerramento) o arquivo é apagado e o texto da conversa continua; "Guardar" tira da limpeza.
 */
class ArquivoAtendimento
{
    public const DISCO = 'documentos';

    public const MAX_KB = 10240; // o mesmo upload_max_filesize do servidor

    private const TIPOS = [
        'image/jpeg' => ['jpg', 'imagem'], 'image/png' => ['png', 'imagem'], 'image/webp' => ['webp', 'imagem'],
        'application/pdf' => ['pdf', 'documento'],
        'audio/ogg' => ['ogg', 'audio'], 'application/ogg' => ['ogg', 'audio'], 'audio/mpeg' => ['mp3', 'audio'],
        'audio/mp4' => ['m4a', 'audio'], 'audio/x-m4a' => ['m4a', 'audio'], 'audio/webm' => ['webm', 'audio'],
        'audio/aac' => ['aac', 'audio'], 'audio/x-hx-aac-adts' => ['aac', 'audio'], 'audio/amr' => ['amr', 'audio'],
        'audio/wav' => ['wav', 'audio'], 'audio/x-wav' => ['wav', 'audio'],
    ];

    private const MIME = [
        'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf',
        'ogg' => 'audio/ogg', 'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'webm' => 'audio/webm', 'aac' => 'audio/aac', 'amr' => 'audio/amr', 'wav' => 'audio/wav',
        'doc' => 'application/msword', 'xls' => 'application/vnd.ms-excel', 'txt' => 'text/plain',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'odt' => 'application/vnd.oasis.opendocument.text', 'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
    ];

    /**
     * Descobre o que é pelo conteúdo.
     *
     * @param  bool  $audio  veio como mensagem de voz: o celular e o navegador gravam som em mp4/webm, que parecem vídeo
     * @return array{ext: string, mime: string, tipo: string}|null null = tipo não aceito
     */
    public function identificar(string $bytes, ?string $nome, bool $audio = false): ?array
    {
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if ($audio) {
            $mime = ['video/mp4' => 'audio/mp4', 'video/webm' => 'audio/webm'][$mime] ?? $mime;
        }
        [$ext, $tipo] = self::TIPOS[$mime] ?? [$this->documento($bytes, $mime, strtolower(pathinfo((string) $nome, PATHINFO_EXTENSION))), 'documento'];

        return $ext ? ['ext' => $ext, 'mime' => self::MIME[$ext], 'tipo' => $tipo] : null;
    }

    /** Word, Excel, LibreOffice e texto: a extensão precisa bater com o conteúdo */
    private function documento(string $bytes, string $mime, string $ext): ?string
    {
        $certo = match ($ext) {
            'docx' => str_starts_with($bytes, "PK\x03\x04") && str_contains($bytes, 'word/document.xml') && !str_contains($bytes, 'vbaProject.bin'),
            'xlsx' => str_starts_with($bytes, "PK\x03\x04") && str_contains($bytes, 'xl/workbook.xml') && !str_contains($bytes, 'vbaProject.bin'),
            'odt', 'ods' => str_starts_with($bytes, "PK\x03\x04") && str_contains(substr($bytes, 0, 200), self::MIME[$ext]),
            'doc', 'xls' => str_starts_with($bytes, "\xD0\xCF\x11\xE0"),
            'txt' => $mime === 'text/plain',
            default => false,
        };

        return $certo ? $ext : null;
    }

    /** Grava no armazenamento e devolve as colunas da mensagem */
    public function guardar(string $bytes, array $info, ?string $nome): array
    {
        $caminho = 'whatsapp/' . now()->format('Y/m') . '/' . Str::random(40) . '.' . $info['ext'];
        Storage::disk(self::DISCO)->put($caminho, $bytes);

        return ['arquivo_caminho' => $caminho, 'arquivo_nome' => $this->nome($nome, $info), 'arquivo_mime' => $info['mime'],
            'arquivo_tipo' => $info['tipo'], 'arquivo_bytes' => strlen($bytes)];
    }

    private function nome(?string $nome, array $info): string
    {
        $nome = trim(preg_replace('/[\/\\\\\p{C}]+/u', '-', mb_scrub((string) $nome)));
        if ($nome === '') {
            $nome = ['imagem' => 'foto', 'audio' => 'audio'][$info['tipo']] ?? 'documento';
        }
        $ext = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
        $igual = $ext === $info['ext'] || ($ext === 'jpeg' && $info['ext'] === 'jpg');

        return $igual && mb_strlen($nome) <= 190 ? $nome : mb_substr($nome, 0, 180) . '.' . $info['ext'];
    }

    /**
     * Arquivo que o n8n trouxe junto com a mensagem: colunas dele, ou o aviso de que não veio.
     * Um arquivo recusado nunca impede a mensagem de entrar.
     */
    public function receber(?array $arquivo, ?string $tipo): array
    {
        $aviso = fn (string $motivo) => ['arquivo_aviso' => mb_substr('Enviou ' . ($tipo ?: 'arquivo') . ": veja no celular ({$motivo})", 0, 160)];
        $base64 = $arquivo['base64'] ?? null;
        if (!is_string($base64) || $base64 === '') {
            return $aviso(in_array($tipo, ['vídeo', 'video'], true) ? 'vídeos não são trazidos para o sistema' : ($arquivo['motivo'] ?? 'não foi possível trazer'));
        }
        if (strlen($base64) > self::MAX_KB * 1024 * 4 / 3 + 4) {
            return $aviso('maior que ' . self::MAX_KB / 1024 . ' MB');
        }
        $bytes = base64_decode($base64, true);
        $info = $bytes ? $this->identificar($bytes, $arquivo['nome'] ?? null, in_array($tipo, ['áudio', 'audio'], true)) : null;
        if (!$info) {
            return $aviso('tipo de arquivo não aceito');
        }
        try {
            return $this->guardar($bytes, $info, $arquivo['nome'] ?? null);
        } catch (\Throwable $e) {
            report($e);

            return $aviso('falha ao guardar');
        }
    }

    public function apagar(string $caminho): void
    {
        Storage::disk(self::DISCO)->delete($caminho);
    }

    /** Apaga os arquivos dos atendimentos encerrados há mais tempo que o prazo. Devolve quantos apagou */
    public function limpar(): int
    {
        $dias = Configuracao::atual()->arquivos_dias;
        if (!$dias) {
            return 0;
        }
        $n = 0;
        Mensagem::whereNotNull('arquivo_caminho')->whereNull('arquivo_guardado_em')
            ->whereHas('conversa', fn ($q) => $q->where('status', 'encerrada')->where('encerrada_em', '<', now()->subDays($dias)))
            ->chunkById(200, function ($lote) use (&$n) {
                foreach ($lote as $m) {
                    try {
                        $this->apagar($m->arquivo_caminho);
                    } catch (\Throwable $e) {
                        report($e); // tenta de novo amanhã

                        continue;
                    }
                    $m->update(['arquivo_caminho' => null, 'arquivo_removido_em' => now()]);
                    $n++;
                }
            });

        return $n;
    }

    public static function tamanho(?int $bytes): string
    {
        return $bytes >= 1024 ** 3 ? number_format($bytes / 1024 ** 3, 1, ',', '.') . ' GB'
            : ($bytes >= 1024 ** 2 ? number_format($bytes / 1024 ** 2, 1, ',', '.') . ' MB' : ceil($bytes / 1024) . ' KB');
    }

    /** @return array{arquivos: int, bytes: int, guardados: int} */
    public function uso(): array
    {
        $q = Mensagem::whereNotNull('arquivo_caminho');

        return ['arquivos' => (clone $q)->count(), 'bytes' => (int) (clone $q)->sum('arquivo_bytes'), 'guardados' => (clone $q)->whereNotNull('arquivo_guardado_em')->count()];
    }
}
