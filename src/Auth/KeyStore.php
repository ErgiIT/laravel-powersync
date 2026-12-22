<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Auth;

use Firebase\JWT\JWT;
use OpenSSLAsymmetricKey;
use RuntimeException;

class KeyStore
{
    public const ALGORITHM = 'RS256';

    public function path(): string
    {
        return storage_path('powersync-private.key');
    }

    public function privateKey(): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_get_private($this->pem());

        if ($key === false || openssl_pkey_get_details($key)['type'] !== OPENSSL_KEYTYPE_RSA) {
            throw new RuntimeException('The PowerSync private key is not a valid RSA key in PEM format.');
        }

        return $key;
    }

    public function keyId(): string
    {
        return $this->jwk()['kid'];
    }

    /** @return array{keys: list<array<string, string>>} */
    public function jwks(): array
    {
        return ['keys' => [$this->jwk()]];
    }

    /** @return array<string, string> */
    private function jwk(): array
    {
        $rsa = openssl_pkey_get_details($this->privateKey())['rsa'];

        // RFC 7638 thumbprint: these three members, in this order, or the kid is not standard.
        $members = [
            'e' => JWT::urlsafeB64Encode($rsa['e']),
            'kty' => 'RSA',
            'n' => JWT::urlsafeB64Encode($rsa['n']),
        ];

        return $members + [
            'kid' => JWT::urlsafeB64Encode(hash('sha256', json_encode($members, JSON_THROW_ON_ERROR), true)),
            'alg' => self::ALGORITHM,
            'use' => 'sig',
        ];
    }

    private function pem(): string
    {
        $configured = config('powersync.private_key');

        if (filled($configured)) {
            return str_replace('\n', "\n", $configured);
        }

        if (! is_file($this->path())) {
            throw new RuntimeException('No PowerSync private key found. Run: php artisan powersync:keys');
        }

        return (string) file_get_contents($this->path());
    }
}
