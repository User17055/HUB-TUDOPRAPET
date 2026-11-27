<?php
declare(strict_types=1);

final class Crypto
{
    private static function key(): string
    {
        return hash('sha256', Env::require('APP_KEY'), true);
    }

    public static function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) throw new RuntimeException('Falha ao criptografar credencial.');
        return base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(string $encrypted): string
    {
        $data = base64_decode($encrypted, true);
        if ($data === false || strlen($data) < 29) throw new RuntimeException('Credencial criptografada inválida.');
        $plain = openssl_decrypt(substr($data, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($data, 0, 12), substr($data, 12, 16));
        if ($plain === false) throw new RuntimeException('Não foi possível descriptografar a credencial.');
        return $plain;
    }
}
