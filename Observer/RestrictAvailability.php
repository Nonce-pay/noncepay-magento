<?php

declare(strict_types=1);

namespace NoncePay\Payment\Observer;

use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Payment\Model\MethodInterface;
use Magento\Quote\Api\Data\CartInterface;
use NoncePay\Payment\Core\Settings;
use NoncePay\Payment\Model\Config;

/**
 * Hides the method when it is misconfigured or the cart currency is one NoncePay does not price.
 */
class RestrictAvailability implements ObserverInterface
{
    /**
     * @param Config $config
     */
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer)
    {
        $event = $observer->getEvent();
        $method = $event->getData('method_instance');
        $result = $event->getData('result');
        $quote = $event->getData('quote');
        if (!$method instanceof MethodInterface || $method->getCode() !== Config::CODE
            || !$result instanceof DataObject || !$result->getData('is_available')
            || !$quote instanceof CartInterface
        ) {
            return;
        }
        $settings = $this->config->settings((int) $quote->getStoreId());
        $currency = (string) $quote->getCurrency()?->getQuoteCurrencyCode();
        if ($settings->errors || !Settings::currencySupported($currency)) {
            $result->setData('is_available', false);
        }
    }
}
