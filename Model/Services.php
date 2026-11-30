<?php

declare(strict_types=1);

namespace NoncePay\Payment\Model;

use Magento\Framework\UrlInterface;
use Magento\Sales\Model\Order;
use NoncePay\Payment\Core\Api;
use NoncePay\Payment\Core\Callback;
use NoncePay\Payment\Core\Links;
use NoncePay\Payment\Core\PublicKey;
use NoncePay\Payment\Core\Settings;

/**
 * Builds the Magento-independent NoncePay services with the store's configuration.
 */
class Services
{
    /**
     * @param Config $config
     * @param LinkStore $store
     * @param ShopInterface $shop
     * @param Http $http
     * @param Log $log
     * @param UrlInterface $url
     */
    public function __construct(
        private readonly Config $config,
        private readonly LinkStore $store,
        private readonly Shop $shop,
        private readonly Http $http,
        private readonly Log $log,
        private readonly UrlInterface $url
    ) {
    }

    /**
     * The payment links of a store view.
     *
     * @param int|null $storeId
     * @return Links
     */
    public function links(?int $storeId = null): Links
    {
        $settings = $this->config->settings($storeId);
        return new Links($settings, $this->store, $this->api($settings), time());
    }

    /**
     * The signed callback handler.
     *
     * @return Callback
     */
    public function callback(): Callback
    {
        $api = $this->api($this->config->settings());
        return new Callback($this->store, $this->shop, new PublicKey($api, $this->store), time());
    }

    /**
     * What a payment link needs to know about an order.
     *
     * @param Order $order
     * @return array
     */
    public function orderData(Order $order): array
    {
        $orderId = (int) $order->getId();
        $total = $order->getGrandTotal();
        return [
            'id' => $orderId,
            'increment_id' => (string) $order->getIncrementId(),
            // A freshly computed total can be a float; four decimals is the precision of the sales tables.
            'total' => is_float($total) ? sprintf('%.4F', $total) : (string) $total,
            'currency' => (string) $order->getOrderCurrencyCode(),
            'description' => (string) __('Order #%1', $order->getIncrementId()),
            'callback_url' => $this->url->getUrl('noncepay/payment/callback', [
                '_secure' => true,
                '_nosid' => true,
                '_query' => ['order_id' => $orderId],
            ]),
            'return_url' => $this->url->getUrl('noncepay/payment/return', ['_secure' => true, '_nosid' => true]),
            'pending_lifetime' => $this->config->pendingLifetime((int) $order->getStoreId()),
        ];
    }

    /**
     * The API client, logging its calls in debug mode.
     *
     * @param Settings $settings
     * @return Api
     */
    private function api(Settings $settings): Api
    {
        return new Api($settings->apiBase, $this->http, function (string $path, string $url, $response): void {
            $this->log->debug('API ' . $path, ['url' => $url, 'response' => $response]);
        });
    }
}
