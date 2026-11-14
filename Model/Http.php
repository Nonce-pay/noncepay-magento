<?php

declare(strict_types=1);

namespace NoncePay\Payment\Model;

use Magento\Framework\HTTP\Client\CurlFactory;
use NoncePay\Payment\Core\Api;

/**
 * The HTTP transport of the NoncePay API client: a GET without redirects.
 */
class Http
{
    /**
     * @param CurlFactory $curlFactory
     */
    public function __construct(private readonly CurlFactory $curlFactory)
    {
    }

    /**
     * GET $url.
     *
     * @param string $url
     * @return array{0:int,1:string} HTTP status (0 when unreachable) and body (or the error).
     */
    public function __invoke(string $url): array
    {
        $curl = $this->curlFactory->create();
        $curl->setTimeout(15);
        $curl->setOptions([
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        ]);
        $curl->addHeader('Accept', 'application/json');
        $curl->addHeader('User-Agent', 'NoncePay-for-Magento/' . Api::VERSION);
        try {
            $curl->get($url);
        } catch (\Exception $e) {
            return [0, $e->getMessage()];
        }
        return [(int) $curl->getStatus(), (string) $curl->getBody()];
    }
}
