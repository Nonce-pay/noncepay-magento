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
 * The NoncePay webhook: API v2 events (NoncePay-Signature), and the v1 callbacks (x-ca-signature) of the
 * links of orders placed before 0.2.0.
 *
 * Exempt from the form key check: it is authenticated by its signature instead.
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
        $event = $this->request->getHeader('NoncePay-Signature');
        $signature = $this->request->getHeader('x-ca-signature');
        $body = (string) $this->request->getContent();
        $query = (array) $this->request->getQuery()->toArray();
        $callback = $this->services->callback();
        [$status, $body] = is_string($event) && $event !== ''
            ? $callback->handleEvent($body, $event, $query)
            : $callback->handle($body, is_string($signature) ? $signature : '', $query);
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
