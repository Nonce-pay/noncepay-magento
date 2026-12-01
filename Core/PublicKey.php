<?php

declare(strict_types=1);

namespace NoncePay\Payment\Core;

/**
 * Verifies a NoncePay signature (base64 RSA-SHA256, PKCS#1 v1.5): x-ca-signature over a v1 callback body,
 * or the v1 part of NoncePay-Signature over "<t>.<body>" of a v2 event. Both use the same key.
 *
 * The key is fetched from /v2/public-key and cached; on a failed check it is fetched again
 * (at most once an hour, with a 15-minute pause after an error), so a rotated key is picked up.
 */
class PublicKey
{
    public const CACHE = 'pubkey';
    public const RETRY = 'pubkey_retry_after';

    /** @var callable(): int */
    private $clock;

    /**
     * @param Api $api
     * @param StoreInterface $store
     * @param callable|null $clock
     */
    public function __construct(
        private readonly Api $api,
        private readonly StoreInterface $store,
        ?callable $clock = null
    ) {
        $this->clock = $clock ?: 'time';
    }

    /**
     * Whether $signature signs exactly $data.
     *
     * @param string $data
     * @param string $signature
     * @return bool
     */
    public function verify(string $data, string $signature): bool
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction -- the signature header is base64.
        $raw = base64_decode($signature, true);
        if ($signature === '' || $raw === false || $raw === '') {
            return false;
        }
        $key = $this->key(false);
        if ($key !== '' && self::check($data, $raw, $key)) {
            return true;
        }
        $fresh = $this->key(true);
        return $fresh !== '' && $fresh !== $key && self::check($data, $raw, $fresh);
    }

    /**
     * Verify with one PEM key.
     *
     * @param string $data
     * @param string $raw
     * @param string $pem
     * @return bool
     */
    private static function check(string $data, string $raw, string $pem): bool
    {
        $key = openssl_pkey_get_public($pem);
        return $key !== false && openssl_verify($data, $raw, $key, OPENSSL_ALGO_SHA256) === 1;
    }

    /**
     * The cached key, fetched when missing or, on $refresh, older than an hour.
     *
     * @param bool $refresh
     * @return string
     */
    private function key(bool $refresh): string
    {
        $now = (int) ($this->clock)();
        $cached = json_decode((string) $this->store->getValue(self::CACHE), true);
        $pem = is_array($cached) && !empty($cached['pem']) ? (string) $cached['pem'] : '';
        if ($pem !== '' && (!$refresh || $now - (int) $cached['fetched_at'] < 3600)) {
            return $pem;
        }
        if ((int) $this->store->getValue(self::RETRY) > $now) {
            return $pem;
        }
        try {
            $fresh = $this->api->publicKey();
        } catch (ApiException $e) {
            $this->store->setValue(self::RETRY, (string) ($now + 900));
            return $pem;
        }
        $this->store->setValue(self::CACHE, (string) json_encode(['pem' => $fresh, 'fetched_at' => $now]));
        return $fresh;
    }
}
