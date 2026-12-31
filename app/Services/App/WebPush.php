<?php

namespace App\Services\App;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Notificação no celular (Web Push), escrita aqui mesmo, sem biblioteca de terceiros:
 * - assinatura VAPID (RFC 8292): JWT ES256 assinado com a chave da ASPRA;
 * - conteúdo criptografado (RFC 8291, "aes128gcm"): só o aparelho do associado consegue ler.
 * Funciona no Android (Chrome/app), no computador e no iPhone/iPad com o app na Tela de Início (iOS 16.4+).
 */
class WebPush
{
    private const PREFIXO_CHAVE_PUBLICA = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public static function b64(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function deB64(string $txt): string
    {
        return (string) base64_decode(strtr($txt, '-_', '+/') . str_repeat('=', (4 - strlen($txt) % 4) % 4));
    }

    /** Par de chaves P-256: ['publica' => 65 bytes, 'privada' => 32 bytes], em base64url */
    public static function gerarChaves(): array
    {
        $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $ec = openssl_pkey_get_details($k)['ec'];

        return ['publica' => self::b64(self::ponto($ec)), 'privada' => self::b64(str_pad($ec['d'], 32, "\0", STR_PAD_LEFT))];
    }

    private static function ponto(array $ec): string
    {
        return "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    public static function pemPublica(string $ponto65): string
    {
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin(self::PREFIXO_CHAVE_PUBLICA) . $ponto65), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    public static function pemPrivada(string $d32, string $ponto65): string
    {
        $der = hex2bin('30770201010420') . $d32 . hex2bin('a00a06082a8648ce3d030107a144034200') . $ponto65;

        return "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n";
    }

    /** Assinatura DER do OpenSSL → r||s (64 bytes), como o JWT ES256 exige */
    public static function derParaBruta(string $der): string
    {
        $pos = 2 + (ord($der[1]) & 0x80 ? (ord($der[1]) & 0x7f) : 0);
        $partes = [];
        for ($i = 0; $i < 2; $i++) {
            $tam = ord($der[$pos + 1]);
            $partes[] = str_pad(ltrim(substr($der, $pos + 2, $tam), "\0"), 32, "\0", STR_PAD_LEFT);
            $pos += 2 + $tam;
        }

        return $partes[0] . $partes[1];
    }

    public function __construct(private string $publica, private string $privada, private string $assunto) {}

    public static function configurado(): ?self
    {
        $pub = (string) config('services.webpush.publica');
        $priv = (string) config('services.webpush.privada');

        return $pub && $priv ? new self($pub, $priv, (string) config('services.webpush.assunto', 'mailto:contato@asprarn.com.br')) : null;
    }

    public function vapid(string $endpoint): string
    {
        $u = parse_url($endpoint);
        $cab = self::b64(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $corpo = self::b64(json_encode(['aud' => $u['scheme'] . '://' . $u['host'], 'exp' => time() + 12 * 3600, 'sub' => $this->assunto]));
        $chave = openssl_pkey_get_private(self::pemPrivada(self::deB64($this->privada), self::deB64($this->publica)));
        if (!$chave || !openssl_sign("{$cab}.{$corpo}", $der, $chave, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Chave VAPID inválida (confira VAPID_PUBLIC_KEY e VAPID_PRIVATE_KEY).');
        }

        return 'vapid t=' . "{$cab}.{$corpo}." . self::b64(self::derParaBruta($der)) . ', k=' . $this->publica;
    }

    /** Criptografa para o aparelho (RFC 8291). $p256dh e $auth vêm da inscrição do navegador. */
    public static function criptografar(string $mensagem, string $p256dh, string $auth, ?array $efemera = null, ?string $sal = null): string
    {
        $uaPub = self::deB64($p256dh);
        $authSecret = self::deB64($auth);
        if (strlen($uaPub) !== 65 || strlen($authSecret) !== 16) {
            throw new RuntimeException('Inscrição do aparelho inválida.');
        }
        $k = $efemera ? openssl_pkey_get_private(self::pemPrivada($efemera['d'], $efemera['pub'])) : openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $asPub = $efemera['pub'] ?? self::ponto(openssl_pkey_get_details($k)['ec']);
        $segredo = openssl_pkey_derive(openssl_pkey_get_public(self::pemPublica($uaPub)), $k, 32);
        if ($segredo === false) {
            throw new RuntimeException('Falha no acordo de chaves com o aparelho.');
        }
        $ikm = hash_hkdf('sha256', $segredo, 32, "WebPush: info\0" . $uaPub . $asPub, $authSecret);
        $sal ??= random_bytes(16);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $sal);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $sal);
        $cifrado = openssl_encrypt($mensagem . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);

        return $sal . pack('N', 4096) . chr(65) . $asPub . $cifrado . $tag;
    }

    /** Envia. Devolve o código HTTP (404/410 = inscrição vencida, deve ser apagada). */
    public function enviar(string $endpoint, string $p256dh, string $auth, array $dados, int $validade = 86400, bool $urgente = false): int
    {
        $corpo = self::criptografar(json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $p256dh, $auth);
        $resp = Http::timeout(15)->withHeaders([
            'Authorization' => $this->vapid($endpoint), 'Content-Encoding' => 'aes128gcm', 'TTL' => (string) $validade, 'Urgency' => $urgente ? 'high' : 'normal',
        ])->withBody($corpo, 'application/octet-stream')->post($endpoint);

        return $resp->status();
    }
}
