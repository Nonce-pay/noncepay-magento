<?php

declare(strict_types=1);

namespace NoncePay\Payment\Model;

use Psr\Log\LoggerInterface;

/**
 * Writes var/log/noncepay.log: problems always, the rest only with the debug log on. Never a secret.
 */
class Log
{
    /**
     * @param LoggerInterface $logger
     * @param Config $config
     */
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly Config $config
    ) {
    }

    /**
     * Log when the debug log is on.
     *
     * @param string $message
     * @param array $context
     * @return void
     */
    public function debug(string $message, array $context = []): void
    {
        if ($this->config->isDebug()) {
            $this->logger->info($message, $context);
        }
    }

    /**
     * Always log.
     *
     * @param string $message
     * @param array $context
     * @return void
     */
    public function warning(string $message, array $context = []): void
    {
        $this->logger->warning($message, $context);
    }
}
