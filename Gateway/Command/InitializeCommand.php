<?php

declare(strict_types=1);

namespace NoncePay\Payment\Gateway\Command;

use Magento\Payment\Gateway\CommandInterface;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Sales\Model\Order;

/**
 * Places the order in pending_payment, without its confirmation email: it is paid on the NoncePay page.
 */
class InitializeCommand implements CommandInterface
{
    /**
     * @inheritdoc
     */
    public function execute(array $commandSubject)
    {
        $stateObject = SubjectReader::readStateObject($commandSubject);
        $stateObject->setData('state', Order::STATE_PENDING_PAYMENT);
        $stateObject->setData('status', Order::STATE_PENDING_PAYMENT);
        $stateObject->setData('is_notified', false);

        $order = SubjectReader::readPayment($commandSubject)->getPayment()->getOrder();
        $order->setCanSendNewEmailFlag(false);
        return null;
    }
}
