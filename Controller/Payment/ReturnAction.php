<?php

declare(strict_types=1);

namespace NoncePay\Payment\Controller\Payment;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect as RedirectResult;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Result\Page;
use Magento\Sales\Api\OrderRepositoryInterface;
use NoncePay\Payment\Model\Services;
use NoncePay\Payment\Model\Shop;

/**
 * Where the payment page sends the customer once the link is paid (noncepay/payment/return), with
 * link_id, success_token and, for a v2 checkout, checkout_id: the link is found by its success token.
 *
 * Shows the success page only once the signed callback captured the order; until then a page that
 * says the payment is being confirmed and reloads itself. This redirect never marks anything paid.
 */
class ReturnAction implements HttpGetActionInterface
{
    private const REFRESH_LIMIT = 40;

    /**
     * @param RequestInterface $request
     * @param ResultFactory $resultFactory
     * @param CheckoutSession $checkoutSession
     * @param OrderRepositoryInterface $orders
     * @param ManagerInterface $messageManager
     * @param UrlInterface $url
     * @param Services $services
     * @param ShopInterface $shop
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly ResultFactory $resultFactory,
        private readonly CheckoutSession $checkoutSession,
        private readonly OrderRepositoryInterface $orders,
        private readonly ManagerInterface $messageManager,
        private readonly UrlInterface $url,
        private readonly Services $services,
        private readonly Shop $shop
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $token = (string) $this->request->getParam('success_token');
        $row = $this->services->links()->returningLink($token);
        if ($row === null) {
            $this->messageManager->addErrorMessage(__('We could not find this payment.'));
            /** @var RedirectResult $redirect */
            $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
            return $redirect->setPath('checkout/cart');
        }

        $order = $this->orders->get((int) $row['order_id']);
        if ($this->shop->isCaptured((int) $order->getEntityId(), (string) $row['link_id'])) {
            $this->checkoutSession->setLastQuoteId($order->getQuoteId());
            $this->checkoutSession->setLastSuccessQuoteId($order->getQuoteId());
            $this->checkoutSession->setLastOrderId($order->getEntityId());
            $this->checkoutSession->setLastRealOrderId($order->getIncrementId());
            $this->checkoutSession->setLastOrderStatus($order->getStatus());
            /** @var RedirectResult $redirect */
            $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
            return $redirect->setPath('checkout/onepage/success');
        }

        /** @var Page $page */
        $page = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $page->getConfig()->getTitle()->set(__('Confirming your payment'));
        $block = $page->getLayout()->getBlock('noncepay.confirming');
        if ($block) {
            $block->setData('order_number', $order->getIncrementId());
            $attempt = (int) $this->request->getParam('n');
            if ($attempt < self::REFRESH_LIMIT) {
                $block->setData('refresh_url', $this->url->getUrl('noncepay/payment/return', [
                    '_secure' => true,
                    '_nosid' => true,
                    '_query' => ['success_token' => $token, 'n' => $attempt + 1],
                ]));
            }
        }
        return $page;
    }
}
