<?php

declare(strict_types=1);

namespace NoncePay\Payment\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use NoncePay\Payment\Core\Settings;

/**
 * Reads the payment method configuration (Stores > Configuration > Sales > Payment Methods > NoncePay).
 */
class Config
{
    public const CODE = 'noncepay';

    private const FIELDS = [
        'address_evm', 'address_tron', 'address_btc', 'address_ltc', 'address_bch', 'address_doge', 'address_sol',
        'coins', 'merchant_name', 'logo_url', 'tolerance', 'api_base', 'test_mode',
    ];

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(private readonly ScopeConfigInterface $scopeConfig)
    {
    }

    /**
     * The checked settings of a store view.
     *
     * @param int|null $storeId
     * @return Settings
     */
    public function settings(?int $storeId = null): Settings
    {
        $params = [];
        foreach (self::FIELDS as $field) {
            $params[$field] = (string) $this->value('payment/' . self::CODE . '/' . $field, $storeId);
        }
        $params['store_name'] = (string) $this->value('general/store_information/name', $storeId);
        return Settings::fromParams($params);
    }

    /**
     * Whether API calls and every callback are logged.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isDebug(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag('payment/' . self::CODE . '/debug', ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * Minutes after which Magento cancels a pending_payment order (Sales > Orders Cron Settings).
     *
     * @param int|null $storeId
     * @return int
     */
    public function pendingLifetime(?int $storeId = null): int
    {
        return (int) $this->value('sales/orders/delete_pending_after', $storeId);
    }

    /**
     * A store-view configuration value.
     *
     * @param string $path
     * @param int|null $storeId
     * @return mixed
     */
    private function value(string $path, ?int $storeId): mixed
    {
        return $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId);
    }
}
