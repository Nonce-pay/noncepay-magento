<?php

declare(strict_types=1);

namespace NoncePay\Payment\Core;

/**
 * The order operations the callback needs, behind an interface so the flow runs in tests.
 *
 * A note is a list of lines, each [text with %1 placeholders, arguments], translated by the shop.
 */
interface ShopInterface
{
    /**
     * The order state (pending_payment, processing, canceled...), null when the order is gone.
     *
     * @param int $orderId
     * @return string|null
     */
    public function orderState(int $orderId): ?string;

    /**
     * Whether the order payment was already captured with this link id as transaction id.
     *
     * @param int $orderId
     * @param string $linkId
     * @return bool
     */
    public function isCaptured(int $orderId, string $linkId): bool;

    /**
     * Invoice the order, captured with the link id as transaction id, and move it to processing.
     *
     * @param int $orderId
     * @param string $linkId
     * @param array $note
     * @return void
     */
    public function capture(int $orderId, string $linkId, array $note): void;

    /**
     * Add a comment to the order history.
     *
     * @param int $orderId
     * @param array $note
     * @return void
     */
    public function comment(int $orderId, array $note): void;

    /**
     * Log a callback outcome; a problem is always logged, the rest only in debug mode.
     *
     * @param string $message
     * @param array $context
     * @param bool $problem
     * @return void
     */
    public function log(string $message, array $context, bool $problem = false): void;

    /**
     * Take a named lock without waiting long.
     *
     * @param string $name
     * @return bool
     */
    public function lock(string $name): bool;

    /**
     * Release a named lock.
     *
     * @param string $name
     * @return void
     */
    public function unlock(string $name): void;
}
