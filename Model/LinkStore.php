<?php

declare(strict_types=1);

namespace NoncePay\Payment\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\FlagManager;
use NoncePay\Payment\Core\StoreInterface;

/**
 * The noncepay_payment_link table, and module values (the cached public key) in Magento flags.
 */
class LinkStore implements StoreInterface
{
    public const TABLE = 'noncepay_payment_link';
    private const FLAG_PREFIX = 'noncepay_';

    /**
     * @param ResourceConnection $resource
     * @param FlagManager $flags
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly FlagManager $flags
    ) {
    }

    /**
     * @inheritdoc
     */
    public function reusableLink(int $orderId, string $amount, string $currency, int $validUntil): ?array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::TABLE))
            ->where('order_id = ?', $orderId)
            ->where('amount = ?', $amount)
            ->where('currency = ?', $currency)
            ->where('status = ?', 'open')
            ->where('expires_at > ?', $validUntil)
            ->order('entity_id DESC')
            ->limit(1);
        $row = $connection->fetchRow($select);
        return $row ?: null;
    }

    /**
     * @inheritdoc
     */
    public function findLink(string $linkId): ?array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::TABLE))
            ->where('link_id = ?', $linkId)
            ->limit(1);
        $row = $connection->fetchRow($select);
        return $row ?: null;
    }

    /**
     * @inheritdoc
     */
    public function findLinkByToken(string $token): ?array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::TABLE))
            ->where('success_token = ?', $token)
            ->limit(1);
        $row = $connection->fetchRow($select);
        return $row ?: null;
    }

    /**
     * @inheritdoc
     */
    public function insertLink(array $row): void
    {
        $this->resource->getConnection()->insert($this->resource->getTableName(self::TABLE), $row);
    }

    /**
     * @inheritdoc
     */
    public function markPaid(string $linkId, int $now, ?string $paidAmount): void
    {
        $data = ['status' => 'paid', 'paid_at' => $now];
        if ($paidAmount !== null) {
            $data['paid_amount'] = $paidAmount;
        }
        $this->resource->getConnection()->update(
            $this->resource->getTableName(self::TABLE),
            $data,
            ['link_id = ?' => $linkId, 'status = ?' => 'open']
        );
    }

    /**
     * @inheritdoc
     */
    public function getValue(string $name): ?string
    {
        $value = $this->flags->getFlagData(self::FLAG_PREFIX . $name);
        return $value === null ? null : (string) $value;
    }

    /**
     * @inheritdoc
     */
    public function setValue(string $name, string $value): void
    {
        $this->flags->saveFlag(self::FLAG_PREFIX . $name, $value);
    }
}
