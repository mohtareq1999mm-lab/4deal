<?php

namespace Tests\Support;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Fakes Google's public keys with a throwaway RSA key and signs ID tokens with it.
 */
trait FakesGoogle
{
    private string $googlePrivateKey;

    protected function fakeGoogleKeys(): void
    {
        config(['services.google.client_id' => 'test-client-id']);
        Cache::forget('google.jwks');

        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        $this->googlePrivateKey = $pem;
        $details = openssl_pkey_get_details($key);
        $encode = fn (string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');

        Http::fake([
            'www.googleapis.com/oauth2/v3/certs' => Http::response(['keys' => [[
                'kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => 'test-kid',
                'n' => $encode($details['rsa']['n']), 'e' => $encode($details['rsa']['e']),
            ]]]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    protected function googleIdToken(array $claims = []): string
    {
        return JWT::encode($claims + [
            'iss' => 'https://accounts.google.com',
            'aud' => 'test-client-id',
            'sub' => '1100000000000000001',
            'email' => 'sara@example.com',
            'email_verified' => true,
            'iat' => time() - 10,
            'exp' => time() + 3600,
        ], $this->googlePrivateKey, 'RS256', 'test-kid');
    }
}
