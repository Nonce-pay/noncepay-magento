<?php

declare(strict_types=1);

namespace NoncePay\Payment\Core;

/**
 * The payment method configuration, read from the store configuration and checked.
 *
 * Wallets are checked lightly (format per family); the API checks them strictly when a link is created.
 */
class Settings
{
    public const DEFAULT_API = 'https://api.noncepay.app';

    public const FAMILIES = ['evm', 'tron', 'btc', 'ltc', 'bch', 'doge', 'sol'];

    // NoncePay's fiat list (app/rates/config.ts): a link can only be priced in one of these.
    public const FIAT = [
        'USD', 'EUR', 'GBP', 'CAD', 'JPY', 'AED', 'MYR', 'IDR', 'THB', 'CHF', 'SGD', 'RUB', 'ZAR',
        'TRY', 'LKR', 'RON', 'BGN', 'HUF', 'CZK', 'PHP', 'PLN', 'UGX', 'MXN', 'INR', 'HKD', 'CNY',
        'BRL', 'DKK', 'TWD', 'AUD', 'NGN', 'SEK', 'NOK', 'UAH', 'VND', 'COP', 'NZD',
    ];

    public const MAX_MERCHANT_NAME = 64;

    /** @var array<string,string> family => wallet */
    public array $wallets = [];
    /** @var string Comma-separated ticker paths, empty for every coin of the wallets given */
    public string $coins = '';
    /** @var string */
    public string $merchantName = '';
    /** @var string */
    public string $logoUrl = '';
    /** @var string Percent, 0 to 1 */
    public string $tolerance = '0';
    /** @var string Without trailing slash */
    public string $apiBase = self::DEFAULT_API;
    /** @var bool */
    public bool $testMode = false;
    /** @var array<string,string> field => human-readable problem, empty when usable */
    public array $errors = [];

    /**
     * Read and check the configuration values (keys as in system.xml, plus store_name).
     *
     * @param array $params
     * @return self
     */
    public static function fromParams(array $params): self
    {
        $s = new self();
        $s->testMode = self::flag($params['test_mode'] ?? '');

        foreach (self::FAMILIES as $family) {
            $wallet = trim((string) ($params['address_' . $family] ?? ''));
            if ($wallet === '') {
                continue;
            }
            if (!self::walletLooksValid($family, $wallet)) {
                $s->errors['address_' . $family] = sprintf(
                    'The %s wallet "%s" does not look like a valid address.',
                    strtoupper($family),
                    $wallet
                );
                continue;
            }
            $s->wallets[$family] = $wallet;
        }
        if (!$s->wallets && !$s->errors) {
            $s->errors['wallets'] = 'Enter at least one receiving wallet.';
        }

        $coins = strtolower((string) preg_replace('/\s+/', '', (string) ($params['coins'] ?? '')));
        if ($coins !== '' && !preg_match('/^[a-z0-9]+(\/[a-z0-9.]+)?(,[a-z0-9]+(\/[a-z0-9.]+)?)*$/', $coins)) {
            $s->errors['coins'] = 'Coins must be a comma-separated list of tickers such as trc20/usdt,bep20/usdt.';
        } else {
            $s->coins = $coins;
        }

        $name = trim((string) ($params['merchant_name'] ?? ''));
        if ($name === '') {
            $name = trim((string) ($params['store_name'] ?? ''));
        }
        $s->merchantName = self::truncate($name, self::MAX_MERCHANT_NAME);

        $logo = trim((string) ($params['logo_url'] ?? ''));
        if ($logo !== '' && !self::isUrl($logo, false)) {
            $s->errors['logo_url'] = 'The logo URL must be an https URL.';
        } else {
            $s->logoUrl = $logo;
        }

        $tolerance = trim((string) ($params['tolerance'] ?? ''));
        $parsed = Decimal::parse($tolerance === '' ? '0' : rtrim($tolerance, '% '));
        if ($parsed === null || Decimal::cmp($parsed, '1') > 0) {
            $s->errors['tolerance'] = 'The tolerance must be a percentage between 0 and 1.';
        } else {
            $s->tolerance = $parsed;
        }

        $api = rtrim(trim((string) ($params['api_base'] ?? '')), '/');
        if ($api === '') {
            $api = self::DEFAULT_API;
        }
        if (!self::isUrl($api, $s->testMode)) {
            $s->errors['api_base'] = $s->testMode
                ? 'The API base URL must be an http or https URL.'
                : 'The API base URL must be an https URL (http is allowed only in test mode).';
        } else {
            $s->apiBase = $api;
        }

        return $s;
    }

    /**
     * Whether NoncePay prices links in this currency.
     *
     * @param string $code
     * @return bool
     */
    public static function currencySupported(string $code): bool
    {
        return in_array(strtoupper($code), self::FIAT, true);
    }

    /**
     * Whether a wallet, split syntax included (0.7@addrA|0.3@addrB), looks valid for its family.
     *
     * @param string $family
     * @param string $wallet
     * @return bool
     */
    public static function walletLooksValid(string $family, string $wallet): bool
    {
        foreach (explode('|', $wallet) as $output) {
            $parts = explode('@', $output);
            if (count($parts) > 2 || (count($parts) === 2 && Decimal::parse($parts[0]) === null)) {
                return false;
            }
            if (!self::addressLooksValid($family, (string) end($parts))) {
                return false;
            }
        }
        return true;
    }

    /**
     * Cut a text to $max characters.
     *
     * @param string $text
     * @param int $max
     * @return string
     */
    public static function truncate(string $text, int $max): string
    {
        return mb_substr($text, 0, $max, 'UTF-8');
    }

    /**
     * Whether one address looks valid for its family.
     *
     * @param string $family
     * @param string $address
     * @return bool
     */
    private static function addressLooksValid(string $family, string $address): bool
    {
        $base58 = '[1-9A-HJ-NP-Za-km-z]';
        switch ($family) {
            case 'evm':
                return (bool) preg_match('/^0x[0-9a-fA-F]{40}$/', $address);
            case 'tron':
                return (bool) preg_match('/^T' . $base58 . '{33}$/', $address);
            case 'sol':
                return (bool) preg_match('/^' . $base58 . '{32,44}$/', $address);
            case 'bch':
                return (bool) preg_match('/^((bitcoincash|bchtest|bchreg):)?[0-9A-Za-z]{25,90}$/', $address);
            default:
                // btc, ltc, doge: base58 legacy/P2SH or bech32.
                return (bool) preg_match('/^(' . $base58 . '{25,40}|[a-z]{2,6}1[0-9a-zA-Z]{6,90})$/', $address);
        }
    }

    /**
     * Whether $url is an absolute https (or, when allowed, http) URL.
     *
     * @param string $url
     * @param bool $allowHttp
     * @return bool
     */
    private static function isUrl(string $url, bool $allowHttp): bool
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction -- a plain syntax check, no request.
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme'])) {
            return false;
        }
        $scheme = strtolower($parts['scheme']);
        return $scheme === 'https' || ($allowHttp && $scheme === 'http');
    }

    /**
     * A yes/no configuration value.
     *
     * @param mixed $value
     * @return bool
     */
    private static function flag(mixed $value): bool
    {
        return in_array(strtolower((string) $value), ['on', 'yes', '1', 'true'], true);
    }
}
