<?php

declare(strict_types=1);

namespace NoncePay\Payment\Core;

/**
 * Persistence for the links created per order and the cached public key.
 *
 * A link row: order_id, link_id (a v1 link uuid, or a v2 checkout id chk_…), payment_url, success_token,
 * amount, currency, tolerance, expires_at, status (open, paid), paid_amount, created_at, paid_at.
 */
interface StoreInterface
{
    /**
     * The newest open link of an order for this amount and currency, still valid at $validUntil.
     *
     * @param int $orderId
     * @param string $amount
     * @param string $currency
     * @param int $validUntil
     * @return array|null
     */
    public function reusableLink(int $orderId, string $amount, string $currency, int $validUntil): ?array;

    /**
     * The link row by its NoncePay id.
     *
     * @param string $linkId
     * @return array|null
     */
    public function findLink(string $linkId): ?array;

    /**
     * The link row holding this success token (compared exactly by the caller).
     *
     * @param string $token
     * @return array|null
     */
    public function findLinkByToken(string $token): ?array;

    /**
     * Store a new link row.
     *
     * @param array $row
     * @return void
     */
    public function insertLink(array $row): void;

    /**
     * Mark an open link handled: its link-paid callback was processed.
     *
     * @param string $linkId
     * @param int $now
     * @param string|null $paidAmount
     * @return void
     */
    public function markPaid(string $linkId, int $now, ?string $paidAmount): void;

    /**
     * A stored module value.
     *
     * @param string $name
     * @return string|null
     */
    public function getValue(string $name): ?string;

    /**
     * Store a module value.
     *
     * @param string $name
     * @param string $value
     * @return void
     */
    public function setValue(string $name, string $value): void;
}
