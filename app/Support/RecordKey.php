<?php

namespace App\Support;

/**
 * Turns a record's number into the key used in web addresses, and back.
 *
 * Plain numbers would let anyone see how many bookings the whole platform has
 * and try their neighbours. A key is the number encrypted with the app key,
 * together with the kind of record, so it cannot be guessed or moved from one
 * kind to another. It is not the lock: company scope and policies still decide
 * who may open what.
 */
class RecordKey
{
    public static function encode(string $kind, int $id): string
    {
        return self::seal($kind, $id, config('app.key'));
    }

    /** The number behind a key, or null for anything this app did not make. */
    public static function decode(string $kind, mixed $key): ?int
    {
        if (! is_string($key) || ! preg_match('/^[A-Za-z0-9_-]{22}$/', $key)) {
            return null;
        }

        foreach ([config('app.key'), ...array_filter(config('app.previous_keys', []))] as $secret) {
            $block = openssl_decrypt(base64_decode(strtr($key, '-_', '+/').'=='), 'aes-256-ecb', self::secret($secret), OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING);

            if ($block !== false && hash_equals(self::mark($kind), substr($block, 0, 8))) {
                $id = unpack('J', substr($block, 8))[1];

                // One record has one address: no second spelling of the same key.
                return hash_equals(self::seal($kind, $id, $secret), $key) ? $id : null;
            }
        }

        return null;
    }

    private static function seal(string $kind, int $id, string $secret): string
    {
        // Exactly one block, and every number is different, so there is no pattern for ECB to give away.
        $block = openssl_encrypt(self::mark($kind).pack('J', $id), 'aes-256-ecb', self::secret($secret), OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING);

        return rtrim(strtr(base64_encode($block), '+/', '-_'), '=');
    }

    private static function mark(string $kind): string
    {
        return substr(hash('sha256', $kind, true), 0, 8);
    }

    private static function secret(string $appKey): string
    {
        return hash_hkdf('sha256', $appKey, 32, 'record-addresses');
    }
}
