<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Auth;

use Firebase\JWT\JWT;
use Illuminate\Contracts\Auth\Authenticatable;
use RuntimeException;

class TokenIssuer
{
    public function __construct(private readonly KeyStore $keys) {}

    public function issue(Authenticatable $user): string
    {
        $url = config('powersync.url');

        if (blank($url)) {
            throw new RuntimeException('POWERSYNC_URL is not set.');
        }

        $issuedAt = now()->getTimestamp();

        return JWT::encode([
            'sub' => (string) $user->getAuthIdentifier(),
            'aud' => $url,
            'iat' => $issuedAt,
            'exp' => $issuedAt + config('powersync.token_lifetime') * 60,
        ], $this->keys->privateKey(), KeyStore::ALGORITHM, $this->keys->keyId());
    }
}
