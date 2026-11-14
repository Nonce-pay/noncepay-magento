<?php

declare(strict_types=1);

namespace NoncePay\Payment\Test\Unit\Support;

use NoncePay\Payment\Core\ShopInterface;

/**
 * Mimics the Magento order operations the callback calls.
 */
final class FakeShop implements ShopInterface
{
    /** @var array<int,array{state:string,last_trans_id:string}> */
    public array $orders = [];
    /** @var array[] order_id, link_id, note */
    public array $captures = [];
    /** @var array<int,string[]> order_id => rendered comments */
    public array $comments = [];
    /** @var array[] message, context, problem */
    public array $logs = [];
    public bool $lockFree = true;
    public bool $refuseCapture = false;

    public function orderState(int $orderId): ?string
    {
        return $this->orders[$orderId]['state'] ?? null;
    }

    public function isCaptured(int $orderId, string $linkId): bool
    {
        return ($this->orders[$orderId]['last_trans_id'] ?? '') === $linkId;
    }

    public function capture(int $orderId, string $linkId, array $note): void
    {
        if ($this->refuseCapture) {
            throw new \RuntimeException('The invoice could not be saved');
        }
        $this->captures[] = ['order_id' => $orderId, 'link_id' => $linkId, 'note' => self::render($note)];
        $this->orders[$orderId]['state'] = 'processing';
        $this->orders[$orderId]['last_trans_id'] = $linkId;
    }

    public function comment(int $orderId, array $note): void
    {
        $this->comments[$orderId][] = self::render($note);
    }

    public function log(string $message, array $context, bool $problem = false): void
    {
        $this->logs[] = ['message' => $message, 'context' => $context, 'problem' => $problem];
    }

    public function lock(string $name): bool
    {
        return $this->lockFree;
    }

    public function unlock(string $name): void
    {
    }

    public function lastLog(): string
    {
        return $this->logs ? $this->logs[count($this->logs) - 1]['message'] : '';
    }

    private static function render(array $note): string
    {
        $lines = [];
        foreach ($note as [$text, $args]) {
            foreach (array_values($args) as $i => $arg) {
                $text = str_replace('%' . ($i + 1), (string) $arg, $text);
            }
            $lines[] = $text;
        }
        return implode(' ', $lines);
    }
}
