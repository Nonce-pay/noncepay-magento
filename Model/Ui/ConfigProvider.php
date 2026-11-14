<?php

declare(strict_types=1);

namespace NoncePay\Payment\Model\Ui;

use Magento\Checkout\Model\ConfigProviderInterface;
use Magento\Framework\UrlInterface;
use NoncePay\Payment\Model\Config;

/**
 * What the checkout renderer of the method needs.
 */
class ConfigProvider implements ConfigProviderInterface
{
    /**
     * @param UrlInterface $url
     */
    public function __construct(private readonly UrlInterface $url)
    {
    }

    /**
     * @inheritdoc
     */
    public function getConfig()
    {
        return [
            'payment' => [
                Config::CODE => [
                    'redirectUrl' => $this->url->getUrl('noncepay/payment/redirect', ['_secure' => true]),
                    'description' => (string) __(
                        'After you place the order, you are sent to the NoncePay payment page to pay in USDT, USDC, '
                        . 'Bitcoin, Ethereum, Solana or another coin.'
                    ),
                ],
            ],
        ];
    }
}
