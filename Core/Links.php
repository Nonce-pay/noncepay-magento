<?php

declare(strict_types=1);

namespace NoncePay\Payment\Core;

/**
 * The payment link behind an order: created on the redirect after the order is placed, reused on reload.
 *
 * New links are API v2 checkouts (link_id chk_…); orders placed before 0.2.0 keep their v1 link.
 */
class Links
{
    // A stored link is reused only while it has at least this long left to be paid.
    public const REUSE_MARGIN = 3600;
    public const MAX_DESCRIPTION = 128;
    public const MAX_LIFETIME = 7 * 86400;
    public const MIN_LIFETIME = 2 * 3600;
    // Room left for confirmations between the link expiry and Magento cancelling the pending order.
    public const CONFIRMATION_MARGIN = 3600;

    /**
     * @param Settings $settings
     * @param StoreInterface $store
     * @param Api $api
     * @param int $now
     */
    public function __construct(
        private readonly Settings $settings,
        private readonly StoreInterface $store,
        private readonly Api $api,
        private readonly int $now
    ) {
    }

    /**
     * The payment page of the order's open link, created when there is none.
     *
     * Order keys: id, increment_id, total, currency, description, callback_url, return_url,
     * pending_lifetime (minutes).
     *
     * @param array $order
     * @return string
     * @throws ApiException
     */
    public function paymentUrl(array $order): string
    {
        $orderId = (int) $order['id'];
        if ($this->settings->errors) {
            throw new ApiException('NoncePay is not configured: ' . implode(' ', $this->settings->errors));
        }
        $currency = strtoupper((string) $order['currency']);
        if (!Settings::currencySupported($currency)) {
            throw new ApiException('NoncePay cannot price an order in ' . $currency);
        }
        $amount = Decimal::parse((string) $order['total']);
        if ($amount === null || Decimal::isZero($amount)) {
            throw new ApiException('Order ' . $orderId . ' has no amount to pay');
        }

        $row = $this->store->reusableLink($orderId, $amount, $currency, $this->now + self::REUSE_MARGIN);
        if ($row) {
            try {
                $linkId = (string) $row['link_id'];
                $status = preg_match(Api::CHECKOUT_ID, $linkId)
                    ? $this->api->checkoutStatus($linkId)
                    : $this->api->linkStatus($linkId);
            } catch (ApiException $e) {
                $status = 'open';
            }
            if ($status === 'open' || $status === 'paid') {
                return (string) $row['payment_url'];
            }
        }

        $expiresAt = $this->now + self::linkLifetime((int) $order['pending_lifetime']);
        $checkout = $this->api->createCheckout($this->checkoutBody($order, $amount, $currency, $expiresAt));
        $this->store->insertLink([
            'order_id' => $orderId,
            'link_id' => $checkout['id'],
            'payment_url' => $checkout['url'],
            'success_token' => $checkout['success_token'],
            'amount' => $amount,
            'currency' => $currency,
            'tolerance' => $this->settings->tolerance,
            'expires_at' => $expiresAt,
            'status' => 'open',
            'created_at' => $this->now,
        ]);
        return $checkout['url'];
    }

    /**
     * The POST /v2/checkouts body for an order.
     *
     * @param array $order
     * @param string $amount
     * @param string $currency
     * @param int $expiresAt
     * @return array
     */
    public function checkoutBody(array $order, string $amount, string $currency, int $expiresAt): array
    {
        $body = [
            'type' => 'payment',
            'amount' => $amount,
            'currency' => strtolower($currency),
            'wallets' => array_map([self::class, 'destination'], $this->settings->wallets),
        ];
        $assets = Assets::fromCoins($this->settings->coins);
        if ($assets) {
            $body['assets'] = $assets;
        }
        $body['webhook_url'] = (string) $order['callback_url'];
        $body['notify_detected'] = false;
        $body['redirect_url'] = (string) $order['return_url'];
        $body['description'] = Settings::truncate((string) $order['description'], self::MAX_DESCRIPTION);
        if ($this->settings->merchantName !== '') {
            $body['merchant_name'] = $this->settings->merchantName;
        }
        if ($this->settings->logoUrl !== '') {
            $body['logo_url'] = $this->settings->logoUrl;
        }
        $body['expires_at'] = gmdate('Y-m-d\TH:i:s\Z', $expiresAt);
        if (!Decimal::isZero($this->settings->tolerance)) {
            $body['tolerance_percent'] = $this->settings->tolerance;
        }
        $body['metadata'] = ['order_id' => (string) $order['increment_id']];
        return $body;
    }

    /**
     * The link row a customer comes back with, found by its success token.
     *
     * @param string $token
     * @return array|null
     */
    public function returningLink(string $token): ?array
    {
        if ($token === '' || strlen($token) > 128) {
            return null;
        }
        $row = $this->store->findLinkByToken($token);
        return $row && hash_equals((string) $row['success_token'], $token) ? $row : null;
    }

    /**
     * A wallet as v2 takes it: the address, or the split 0.7@addressA|0.3@addressB as a list of shares.
     *
     * @param string $wallet
     * @return string|array
     */
    private static function destination(string $wallet): string|array
    {
        $outputs = [];
        foreach (explode('|', $wallet) as $output) {
            $parts = explode('@', $output);
            if (count($parts) !== 2) {
                return $wallet;
            }
            $outputs[] = ['address' => $parts[1], 'share' => $parts[0]];
        }
        return $outputs;
    }

    /**
     * Seconds a link stays payable: Magento cancels a pending_payment order after its pending lifetime
     * (Sales > Orders Cron Settings), so the link ends early enough for its payment to confirm before that.
     *
     * @param int $pendingLifetimeMinutes
     * @return int
     */
    public static function linkLifetime(int $pendingLifetimeMinutes): int
    {
        if ($pendingLifetimeMinutes <= 0) {
            return self::MAX_LIFETIME;
        }
        $lifetime = $pendingLifetimeMinutes * 60 - self::CONFIRMATION_MARGIN;
        return max(self::MIN_LIFETIME, min(self::MAX_LIFETIME, $lifetime));
    }
}
