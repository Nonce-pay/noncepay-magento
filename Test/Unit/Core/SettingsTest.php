<?php

declare(strict_types=1);

namespace NoncePay\Payment\Test\Unit\Core;

use NoncePay\Payment\Core\Settings;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    public function testAValidConfiguration(): void
    {
        $s = Settings::fromParams([
            'address_evm' => ' 0xf39Fd6e51aad88F6F4ce6aB8827279cffFb92266 ',
            'address_tron' => 'TJzXZQhbhJB3dA2TmxmvyPxk2nKsmZ6yWf',
            'address_btc' => '0.7@bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq|0.3@tb1qw508d6qejxtdg4y5r3zarvary0c5xw7kxpjzsx',
            'coins' => 'TRC20/USDT, bep20/usdt,btc',
            'store_name' => 'Acme Store',
            'tolerance' => '0.5',
        ]);
        $this->assertSame([], $s->errors);
        $this->assertSame(['evm', 'tron', 'btc'], array_keys($s->wallets));
        $this->assertSame('trc20/usdt,bep20/usdt,btc', $s->coins);
        $this->assertSame('Acme Store', $s->merchantName);
        $this->assertSame('0.5', $s->tolerance);
        $this->assertSame('https://api.noncepay.app', $s->apiBase);
    }

    public function testRejectsBadValuesPerField(): void
    {
        $s = Settings::fromParams([
            'address_evm' => '0x123',
            'address_sol' => '7EcDhSYGxXyscszYEp35KHN8vvw3svAuLKTzXwCFLtV',
            'coins' => 'usdt;btc',
            'logo_url' => 'http://acme.test/logo.png',
            'tolerance' => '2',
            'api_base' => 'http://localhost:3333',
        ]);
        $this->assertSame(['address_evm', 'coins', 'logo_url', 'tolerance', 'api_base'], array_keys($s->errors));
        $this->assertSame(['sol'], array_keys($s->wallets));
    }

    public function testCoinsAreKnownV1Tickers(): void
    {
        $wallet = ['address_evm' => '0xf39Fd6e51aad88F6F4ce6aB8827279cffFb92266'];
        $this->assertSame('avax-c/usdc.e,eth', Settings::fromParams($wallet + ['coins' => 'avax-c/usdc.e, ETH'])->coins);
        $this->assertSame(['coins'], array_keys(Settings::fromParams($wallet + ['coins' => 'erc20/usdt,erc20/nope'])->errors));
        $this->assertSame(['coins'], array_keys(Settings::fromParams($wallet + ['coins' => 'usdt@tron'])->errors));
    }

    public function testRequiresAWalletAndAllowsHttpOnlyInTestMode(): void
    {
        $this->assertSame(['wallets' => 'Enter at least one receiving wallet.'], Settings::fromParams(['address_doge' => ' '])->errors);
        $s = Settings::fromParams([
            'address_doge' => 'DH5yaieqoZN36fDVciNyRueRGvGLR3mr7L',
            'api_base' => 'http://localhost:3333/',
            'test_mode' => '1',
        ]);
        $this->assertSame([], $s->errors);
        $this->assertSame('http://localhost:3333', $s->apiBase);
    }

    public function testTheMerchantNameOverridesTheStoreNameAndIsCutTo64Characters(): void
    {
        $s = Settings::fromParams([
            'address_evm' => '0xf39Fd6e51aad88F6F4ce6aB8827279cffFb92266',
            'merchant_name' => str_repeat('é', 70),
            'store_name' => 'Acme Store',
        ]);
        $this->assertSame(str_repeat('é', 64), $s->merchantName);
    }

    public function testCurrencies(): void
    {
        $this->assertTrue(Settings::currencySupported('eur'));
        $this->assertFalse(Settings::currencySupported('XAF'));
    }
}
