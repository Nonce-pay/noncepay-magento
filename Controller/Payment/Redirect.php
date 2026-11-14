<?php

declare(strict_types=1);

namespace NoncePay\Payment\Controller\Payment;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect as RedirectResult;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Message\ManagerInterface;
use Magento\Sales\Api\OrderManagementInterface;
use Magento\Sales\Model\Order;
use NoncePay\Payment\Core\Callback;
use NoncePay\Payment\Model\Config;
use NoncePay\Payment\Model\Log;
use NoncePay\Payment\Model\Services;

/**
 * After the order is placed: sends the customer to the payment page of the order's link.
 */
class Redirect implements HttpGetActionInterface
{
    /**
     * @param CheckoutSession $checkoutSession
     * @param ResultFactory $resultFactory
     * @param ManagerInterface $messageManager
     * @param OrderManagementInterface $orderManagement
     * @param Services $services
     * @param Log $log
     */
    public function __construct(
        private readonly CheckoutSession $checkoutSession,
        private readonly ResultFactory $resultFactory,
        private readonly ManagerInterface $messageManager,
        private readonly OrderManagementInterface $orderManagement,
        private readonly Services $services,
        private readonly Log $log
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        /** @var RedirectResult $redirect */
        $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $order = $this->checkoutSession->getLastRealOrder();
        if (!$order->getId() || $order->getPayment()?->getMethod() !== Config::CODE) {
            return $redirect->setPath('checkout/cart');
        }
        if (!in_array($order->getState(), Callback::PAYABLE_STATES, true)) {
            $paid = in_array($order->getState(), [Order::STATE_PROCESSING, Order::STATE_COMPLETE], true);
            return $redirect->setPath($paid ? 'checkout/onepage/success' : 'checkout/cart');
        }

        try {
            $url = $this->services->links((int) $order->getStoreId())->paymentUrl($this->services->orderData($order));
            return $redirect->setUrl($url);
        } catch (\Exception $e) {
            $this->log->warning(
                'Link creation failed',
                ['order' => $order->getIncrementId(), 'error' => $e->getMessage()]
            );
            $this->checkoutSession->restoreQuote();
            $this->orderManagement->cancel((int) $order->getId());
            $this->messageManager->addErrorMessage(__(
                'Crypto payment is not available right now, so order #%1 was cancelled and your cart restored. '
                . 'Please try again later or choose another payment method.',
                $order->getIncrementId()
            ));
            return $redirect->setPath('checkout/cart');
        }
    }
}
