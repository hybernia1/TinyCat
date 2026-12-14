<?php
declare(strict_types=1);

namespace TinyCat\Core\Security;

/** Detached Ed25519 signatures over exact, caller-defined bytes. */
final class SignedMetadata
{
    public const string TINYCAT_PUBLIC_KEY = 'wyxVDrFHXjYsEY/xCfGQAw8G+wSR9+uLKz7fGcCf/Xs=';

    public static function verify(string $data, string $signature, string $key): bool
    {
        if (!function_exists('sodium_crypto_sign_verify_detached')) {
            throw new \RuntimeException('Sodium is required for signature verification.');
        }
        $rawKey = base64_decode(trim($key), true);
        $rawSignature = base64_decode(trim($signature), true);
        if (!is_string($rawKey) || strlen($rawKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new \InvalidArgumentException('Invalid signing key.');
        }
        if (!is_string($rawSignature) || strlen($rawSignature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            throw new \InvalidArgumentException('Invalid signature.');
        }
        return sodium_crypto_sign_verify_detached($rawSignature, $data, $rawKey);
    }
}
