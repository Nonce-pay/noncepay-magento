<?php

declare(strict_types=1);

namespace NoncePay\Payment\Test\Unit\Support;

use NoncePay\Payment\Core\StoreInterface;

final class MemoryStore implements StoreInterface
{
    /** @var array[] */
    public array $links = [];
    /** @var array<string,string> */
    public array $values = [];

    public function reusableLink(int $orderId, string $amount, string $currency, int $validUntil): ?array
    {
        foreach (array_reverse($this->links) as $row) {
            if ($row['order_id'] === $orderId && $row['amount'] === $amount && $row['currency'] === $currency
                && $row['status'] === 'open' && $row['expires_at'] > $validUntil) {
                return $row;
            }
        }
        return null;
    }

    public function findLink(string $linkId): ?array
    {
        foreach ($this->links as $row) {
            if ($row['link_id'] === $linkId) {
                return $row;
            }
        }
        return null;
    }

    public function findLinkByToken(string $token): ?array
    {
        foreach ($this->links as $row) {
            if ($row['success_token'] === $token) {
                return $row;
            }
        }
        return null;
    }

    public function insertLink(array $row): void
    {
        $this->links[] = $row;
    }

    public function markPaid(string $linkId, int $now, ?string $paidAmount): void
    {
        foreach ($this->links as $i => $row) {
            if ($row['link_id'] === $linkId && $row['status'] === 'open') {
                $this->links[$i]['status'] = 'paid';
                $this->links[$i]['paid_at'] = $now;
                $this->links[$i]['paid_amount'] = $paidAmount;
            }
        }
    }

    public function getValue(string $name): ?string
    {
        return $this->values[$name] ?? null;
    }

    public function setValue(string $name, string $value): void
    {
        $this->values[$name] = $value;
    }
}
