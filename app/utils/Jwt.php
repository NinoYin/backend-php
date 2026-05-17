<?php
declare(strict_types=1);

namespace App\Utils;

class Jwt
{
    public static function encode(array $payload, string $secret, int $ttl = 86400): string
    {
        $header = [
            'alg' => 'HS256',
            'typ' => 'JWT',
        ];

        $now = time();

        $payload['iat'] = $payload['iat'] ?? $now;
        $payload['exp'] = $payload['exp'] ?? ($now + $ttl);

        $headerEncoded = self::base64UrlEncode(
            json_encode($header, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );

        $payloadEncoded = self::base64UrlEncode(
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );

        $signature = hash_hmac(
            'sha256',
            $headerEncoded . '.' . $payloadEncoded,
            $secret,
            true
        );

        $signatureEncoded = self::base64UrlEncode($signature);

        return $headerEncoded . '.' . $payloadEncoded . '.' . $signatureEncoded;
    }

    public static function decode(string $token, string $secret): array
    {
        $parts = explode('.', $token);

        if (count($parts) !== 3) {
            throw new AppError('Token inválido', 401);
        }

        [$headerEncoded, $payloadEncoded, $signatureEncoded] = $parts;

        $expected = self::base64UrlEncode(
            hash_hmac(
                'sha256',
                $headerEncoded . '.' . $payloadEncoded,
                $secret,
                true
            )
        );

        if (!hash_equals($expected, $signatureEncoded)) {
            throw new AppError('Token inválido', 401);
        }

        $payloadJson = self::base64UrlDecode($payloadEncoded);
        $payload = json_decode($payloadJson, true);

        if (!is_array($payload)) {
            throw new AppError('Token inválido', 401);
        }

        if (isset($payload['exp']) && time() >= (int) $payload['exp']) {
            throw new AppError('Token expirado', 401);
        }

        return $payload;
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $value): string
    {
        $remainder = strlen($value) % 4;

        if ($remainder > 0) {
            $value .= str_repeat('=', 4 - $remainder);
        }

        return (string) base64_decode(strtr($value, '-_', '+/'));
    }
}