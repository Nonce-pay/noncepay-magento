<?php

declare(strict_types=1);

namespace NoncePay\Payment\Controller\Payment;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\ResultFactory;
use NoncePay\Payment\Model\Services;

/**
 * The NoncePay callback: per-deposit notifications and the signed link-paid notification.
 *
 * Exempt from the form key check: it is authenticated by its x-ca-signature instead.
 */
class Callback implements HttpPostActionInterface, CsrfAwareActionInterface
{
    /**
     * @param HttpRequest $request
     * @param ResultFactory $resultFactory
     * @param Services $services
     */
    public function __construct(
        private readonly HttpRequest $request,
        private readonly ResultFactory $resultFactory,
        private readonly Services $services
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $signature = $this->request->getHeader('x-ca-signature');
        [$status, $body] = $this->services->callback()->handle(
            (string) $this->request->getContent(),
            is_string($signature) ? $signature : '',
            (array) $this->request->getQuery()->toArray()
        );
        /** @var Raw $result */
        $result = $this->resultFactory->create(ResultFactory::TYPE_RAW);
        $result->setHttpResponseCode($status);
        $result->setHeader('Content-Type', 'text/plain; charset=utf-8', true);
        $result->setHeader('Cache-Control', 'no-store', true);
        return $result->setContents($body);
    }

    /**
     * @inheritdoc
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * @inheritdoc
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }
}
