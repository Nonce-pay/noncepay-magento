<?php

declare(strict_types=1);

namespace NoncePay\Payment\Core;

/**
 * The payment link behind an order: created on the redirect after the order is placed, reused on reload.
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
     * Order keys: id, total, currency, description, callback_url, return_url, pending_lifetime (minutes).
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
                $status = $this->api->linkStatus((string) $row['link_id']);
            } catch (ApiException $e) {
                $status = 'open';
            }
            if ($status === 'open' || $status === 'paid') {
                return (string) $row['payment_url'];
            }
        }

        $expiresAt = $this->now + self::linkLifetime((int) $order['pending_lifetime']);
        $link = $this->api->createLink($this->linkQuery($order, $amount, $currency, $expiresAt));
        $this->store->insertLink([
            'order_id' => $orderId,
            'link_id' => $link['link_id'],
            'payment_url' => $link['payment_url'],
            'success_token' => $link['success_token'],
            'amount' => $amount,
            'currency' => $currency,
            'tolerance' => $this->settings->tolerance,
            'expires_at' => $expiresAt,
            'status' => 'open',
            'created_at' => $this->now,
        ]);
        return $link['payment_url'];
    }

    /**
     * The /link/create/ query string for an order.
     *
     * @param array $order
     * @param string $amount
     * @param string $currency
     * @param int $expiresAt
     * @return array
     */
    public function linkQuery(array $order, string $amount, string $currency, int $expiresAt): array
    {
        $query = [
            'kind' => 'payment',
            'value' => $amount,
            'currency' => strtolower($currency),
        ];
        foreach ($this->settings->wallets as $family => $wallet) {
            $query['address_' . $family] = $wallet;
        }
        if ($this->settings->coins !== '') {
            $query['coins'] = $this->settings->coins;
        }
        $query['callback'] = (string) $order['callback_url'];
        $query['json'] = 1;
        $query['redirect_url'] = (string) $order['return_url'];
        $query['item_description'] = Settings::truncate((string) $order['description'], self::MAX_DESCRIPTION);
        if ($this->settings->merchantName !== '') {
            $query['merchant_name'] = $this->settings->merchantName;
        }
        if ($this->settings->logoUrl !== '') {
            $query['logo_url'] = $this->settings->logoUrl;
        }
        $query['expire_at'] = $expiresAt;
        if (!Decimal::isZero($this->settings->tolerance)) {
            $query['tolerance'] = $this->settings->tolerance;
        }
        return $query;
    }

    /**
     * The link row a customer comes back with, when the success token matches.
     *
     * @param string $linkId
     * @param string $token
     * @return array|null
     */
    public function returningLink(string $linkId, string $token): ?array
    {
        if ($linkId === '' || $token === '' || !preg_match('/^[A-Za-z0-9-]{1,64}$/', $linkId)) {
            return null;
        }
        $row = $this->store->findLink($linkId);
        return $row && hash_equals((string) $row['success_token'], $token) ? $row : null;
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
