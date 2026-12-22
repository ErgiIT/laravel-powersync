<?php

declare(strict_types=1);

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Auth\User;

function signedInUser(): User
{
    return (new User)->forceFill(['id' => 42]);
}

function fetchToken(): string
{
    return test()->actingAs(signedInUser())->getJson('/api/powersync/token')->assertOk()->json('token');
}

function tokenHeader(string $token): object
{
    return JWT::jsonDecode(JWT::urlsafeB64Decode(explode('.', $token)[0]));
}

it('returns a token that verifies against the JWKS, with the claims PowerSync needs', function () {
    $this->artisan('powersync:keys')->assertSuccessful();
    $this->freezeSecond();

    $claims = JWT::decode(fetchToken(), JWK::parseKeySet($this->getJson('/api/powersync/jwks')->json()));

    expect($claims->sub)->toBe('42')
        ->and($claims->aud)->toBe('https://test.powersync.journeyapps.com')
        ->and($claims->iat)->toBe(now()->getTimestamp())
        ->and($claims->exp)->toBe(now()->getTimestamp() + 300);
});

it('uses the configured lifetime', function () {
    $this->artisan('powersync:keys');
    config(['powersync.token_lifetime' => 30]);

    $claims = JWT::decode(fetchToken(), JWK::parseKeySet($this->getJson('/api/powersync/jwks')->json()));

    expect($claims->exp - $claims->iat)->toBe(1800);
});

it('returns the PowerSync url next to the token', function () {
    $this->artisan('powersync:keys');

    $this->actingAs(signedInUser())->getJson('/api/powersync/token')
        ->assertJsonPath('powersync_url', 'https://test.powersync.journeyapps.com');
});

it('puts the same kid in the token and the JWKS', function () {
    $this->artisan('powersync:keys');

    $header = tokenHeader(fetchToken());

    expect($header->alg)->toBe('RS256')
        ->and($header->kid)->toBe($this->getJson('/api/powersync/jwks')->json('keys.0.kid'));
});

it('serves the JWKS without a user and without private key parts', function () {
    $this->artisan('powersync:keys');

    $key = $this->getJson('/api/powersync/jwks')->assertOk()->assertJsonCount(1, 'keys')->json('keys.0');

    expect(array_keys($key))->toEqualCanonicalizing(['kty', 'n', 'e', 'kid', 'alg', 'use']);
});

it('refuses a token to a guest', function () {
    $this->artisan('powersync:keys');

    $this->getJson('/api/powersync/token')->assertUnauthorized();
});

it('reads the key from config, with escaped line breaks', function () {
    $this->artisan('powersync:keys');
    $kid = $this->getJson('/api/powersync/jwks')->json('keys.0.kid');
    $file = storage_path('powersync-private.key');
    config(['powersync.private_key' => str_replace("\n", '\n', file_get_contents($file))]);
    unlink($file);

    expect($this->getJson('/api/powersync/jwks')->assertOk()->json('keys.0.kid'))->toBe($kid)
        ->and(tokenHeader(fetchToken())->kid)->toBe($kid);
});

it('says how to fix a missing key or url', function () {
    $this->withoutExceptionHandling();

    expect(fn () => $this->getJson('/api/powersync/jwks'))->toThrow(RuntimeException::class, 'powersync:keys');

    config(['powersync.url' => null]);
    expect(fn () => fetchToken())->toThrow(RuntimeException::class, 'POWERSYNC_URL');
});

it('keeps an existing key unless forced, and writes it owner-only', function () {
    $file = storage_path('powersync-private.key');
    $this->artisan('powersync:keys')->assertSuccessful();
    $first = file_get_contents($file);

    $this->artisan('powersync:keys')->assertFailed();
    expect(file_get_contents($file))->toBe($first)
        ->and(fileperms($file) & 0777)->toBe(0600);

    $this->artisan('powersync:keys', ['--force' => true])->assertSuccessful();
    expect(file_get_contents($file))->not->toBe($first);
});

it('does not write a key file when the key comes from config', function () {
    config(['powersync.private_key' => 'anything']);

    $this->artisan('powersync:keys')->assertFailed();

    expect(storage_path('powersync-private.key'))->not->toBeFile();
});
