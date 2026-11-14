<?php

declare(strict_types=1);

namespace NoncePay\Payment\Model;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Email\Sender\OrderSender;
use Magento\Sales\Model\Order\Payment;
use NoncePay\Payment\Core\ShopInterface;

/**
 * The Magento side of the callback: order state, capture with an invoice, comments, locks and log.
 */
class Shop implements ShopInterface
{
    /**
     * @param OrderRepositoryInterface $orders
     * @param OrderSender $orderSender
     * @param LockManagerInterface $locks
     * @param Log $log
     */
    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly OrderSender $orderSender,
        private readonly LockManagerInterface $locks,
        private readonly Log $log
    ) {
    }

    /**
     * @inheritdoc
     */
    public function orderState(int $orderId): ?string
    {
        $order = $this->order($orderId);
        return $order === null ? null : (string) $order->getState();
    }

    /**
     * @inheritdoc
     */
    public function isCaptured(int $orderId, string $linkId): bool
    {
        $payment = $this->order($orderId)?->getPayment();
        return $payment !== null && (string) $payment->getLastTransId() === $linkId;
    }

    /**
     * @inheritdoc
     */
    public function capture(int $orderId, string $linkId, array $note): void
    {
        /** @var Order $order */
        $order = $this->orders->get($orderId);
        /** @var Payment $payment */
        $payment = $order->getPayment();
        $payment->setTransactionId($linkId);
        $payment->setPreparedMessage($this->text($note));
        $payment->setIsTransactionClosed(true);
        // The signed amount was checked in the order currency; the order is captured whole, in base currency.
        $payment->registerCaptureNotification($order->getBaseTotalDue(), true);
        $this->orders->save($order);

        if (!$order->getEmailSent()) {
            try {
                $this->orderSender->send($order);
            } catch (\Exception $e) {
                $this->log->warning(
                    'Order email not sent',
                    ['order' => $order->getIncrementId(), 'error' => $e->getMessage()]
                );
            }
        }
    }

    /**
     * @inheritdoc
     */
    public function comment(int $orderId, array $note): void
    {
        /** @var Order $order */
        $order = $this->orders->get($orderId);
        $order->addCommentToStatusHistory($this->text($note));
        $this->orders->save($order);
    }

    /**
     * @inheritdoc
     */
    public function log(string $message, array $context, bool $problem = false): void
    {
        if ($problem) {
            $this->log->warning('Callback: ' . $message, $context);
        } else {
            $this->log->debug('Callback: ' . $message, $context);
        }
    }

    /**
     * @inheritdoc
     */
    public function lock(string $name): bool
    {
        return $this->locks->lock($name, 5);
    }

    /**
     * @inheritdoc
     */
    public function unlock(string $name): void
    {
        $this->locks->unlock($name);
    }

    /**
     * The order, or null when it no longer exists.
     *
     * @param int $orderId
     * @return Order|null
     */
    private function order(int $orderId): ?Order
    {
        try {
            /** @var Order $order */
            $order = $this->orders->get($orderId);
            return $order;
        } catch (NoSuchEntityException $e) {
            return null;
        }
    }

    /**
     * Translate a note, line by line.
     *
     * @param array $note
     * @return string
     */
    private function text(array $note): string
    {
        $lines = [];
        foreach ($note as [$text, $args]) {
            // phpcs:ignore Magento2.Translation.ConstantUsage -- the phrases are the literals of Core\Callback.
            $lines[] = (string) __($text, ...array_values($args));
        }
        return implode(' ', $lines);
    }
}
