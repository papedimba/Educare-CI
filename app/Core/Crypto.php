<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Chiffrement applicatif (libsodium secretbox) avec clés versionnées et sous-clés par usage.
 * Format : "v<version>:" . base64(nonce . ciphertext)
 */
final class Crypto
{
    /** @param array<string,string> $keys version => clé maître (32 octets binaires) */
    public function __construct(private readonly array $keys, private readonly string $currentVersion)
    {
        if (!isset($keys[$currentVersion])) {
            throw new RuntimeException('Clé de chiffrement courante absente.');
        }
        foreach ($keys as $k) {
            if (strlen($k) !== SODIUM_CRYPTO_KDF_KEYBYTES) {
                throw new RuntimeException('Clé de chiffrement invalide (32 octets requis).');
            }
        }
    }

    /** Charge APP_KEY ("base64:...") et APP_KEY_PREVIOUS (liste "v1=base64:...,v2=..."). */
    public static function fromEnv(): self
    {
        $current = Env::get('APP_KEY');
        if ($current === null || $current === '') {
            throw new RuntimeException('APP_KEY non défini. Exécuter : php bin/console keys:generate');
        }
        $version = Env::get('APP_KEY_VERSION', '1');
        $keys = [$version => self::decodeKey($current)];
        foreach (array_filter(explode(',', (string) Env::get('APP_KEY_PREVIOUS', ''))) as $pair) {
            [$v, $k] = explode('=', $pair, 2);
            $keys[trim($v)] = self::decodeKey(trim($k));
        }
        return new self($keys, $version);
    }

    public static function generateKey(): string
    {
        return 'base64:' . base64_encode(random_bytes(SODIUM_CRYPTO_KDF_KEYBYTES));
    }

    private static function decodeKey(string $k): string
    {
        $raw = base64_decode(str_starts_with($k, 'base64:') ? substr($k, 7) : $k, true);
        if ($raw === false) {
            throw new RuntimeException('Clé de chiffrement illisible.');
        }
        return $raw;
    }

    private function subKey(string $version, string $purpose): string
    {
        $id = unpack('J', substr(sodium_crypto_generichash($purpose, '', 16), 0, 8))[1] & PHP_INT_MAX;
        return sodium_crypto_kdf_derive_from_key(SODIUM_CRYPTO_SECRETBOX_KEYBYTES, $id, 'EDUCARE1', $this->keys[$version]);
    }

    /** Signature HMAC (liens signés à courte durée). Clé dérivée distincte du chiffrement ; liée à la version courante. */
    public function mac(string $data, string $purpose): string
    {
        return hash_hmac('sha256', $data, $this->subKey($this->currentVersion, 'mac:' . $purpose));
    }

    public function encrypt(string $plain, string $purpose): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $key = $this->subKey($this->currentVersion, $purpose);
        $cipher = sodium_crypto_secretbox($plain, $nonce, $key);
        sodium_memzero($key);
        return 'v' . $this->currentVersion . ':' . base64_encode($nonce . $cipher);
    }

    public function decrypt(string $payload, string $purpose): string
    {
        if (!preg_match('/^v([A-Za-z0-9]+):(.+)$/', $payload, $m) || !isset($this->keys[$m[1]])) {
            throw new RuntimeException('Données chiffrées illisibles.');
        }
        $raw = base64_decode($m[2], true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new RuntimeException('Données chiffrées illisibles.');
        }
        $key = $this->subKey($m[1], $purpose);
        $plain = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $key
        );
        sodium_memzero($key);
        if ($plain === false) {
            throw new RuntimeException('Échec de déchiffrement (données altérées ou mauvaise clé).');
        }
        return $plain;
    }

    public function needsRotation(string $payload): bool
    {
        return !str_starts_with($payload, 'v' . $this->currentVersion . ':');
    }
}
