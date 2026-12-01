<?php

declare(strict_types=1);

namespace NoncePay\Payment\Core;

/**
 * The coins setting stores v1 tickers (trc20/usdt); API v2 names an asset by symbol and network.
 */
class Assets
{
    // NoncePay's ticker registry (app/tickers/config.ts): v1 path => [asset, network].
    public const BY_TICKER = [
        'eth' => ['eth', 'ethereum'],
        'erc20/usdt' => ['usdt', 'ethereum'],
        'erc20/usdc' => ['usdc', 'ethereum'],
        'erc20/1inch' => ['1inch', 'ethereum'],
        'erc20/arb' => ['arb', 'ethereum'],
        'erc20/bnb' => ['bnb', 'ethereum'],
        'erc20/cbbtc' => ['cbbtc', 'ethereum'],
        'erc20/dai' => ['dai', 'ethereum'],
        'erc20/link' => ['link', 'ethereum'],
        'erc20/musd' => ['musd', 'ethereum'],
        'erc20/ondo' => ['ondo', 'ethereum'],
        'erc20/pepe' => ['pepe', 'ethereum'],
        'erc20/pol' => ['pol', 'ethereum'],
        'erc20/pyusd' => ['pyusd', 'ethereum'],
        'erc20/shib' => ['shib', 'ethereum'],
        'erc20/trx' => ['trx', 'ethereum'],
        'erc20/usd1' => ['usd1', 'ethereum'],
        'erc20/wxrp' => ['wxrp', 'ethereum'],
        'erc20/xaut' => ['xaut', 'ethereum'],
        'bep20/bnb' => ['bnb', 'bsc'],
        'bep20/usdt' => ['usdt', 'bsc'],
        'bep20/usdc' => ['usdc', 'bsc'],
        'bep20/1inch' => ['1inch', 'bsc'],
        'bep20/ada' => ['ada', 'bsc'],
        'bep20/btcb' => ['btcb', 'bsc'],
        'bep20/cake' => ['cake', 'bsc'],
        'bep20/dai' => ['dai', 'bsc'],
        'bep20/doge' => ['doge', 'bsc'],
        'bep20/eth' => ['eth', 'bsc'],
        'bep20/ltc' => ['ltc', 'bsc'],
        'bep20/shib' => ['shib', 'bsc'],
        'bep20/trx' => ['trx', 'bsc'],
        'bep20/usd1' => ['usd1', 'bsc'],
        'bep20/xrp' => ['xrp', 'bsc'],
        'polygon/pol' => ['pol', 'polygon'],
        'polygon/usdt' => ['usdt', 'polygon'],
        'polygon/usdc' => ['usdc', 'polygon'],
        'polygon/avax' => ['avax', 'polygon'],
        'polygon/usdc.e' => ['usdc.e', 'polygon'],
        'polygon/weth' => ['weth', 'polygon'],
        'base/eth' => ['eth', 'base'],
        'base/usdc' => ['usdc', 'base'],
        'base/cbbtc' => ['cbbtc', 'base'],
        'base/cbltc' => ['cbltc', 'base'],
        'base/dai' => ['dai', 'base'],
        'base/usdt' => ['usdt', 'base'],
        'arbitrum/eth' => ['eth', 'arbitrum'],
        'arbitrum/usdt0' => ['usdt0', 'arbitrum'],
        'arbitrum/usdc' => ['usdc', 'arbitrum'],
        'arbitrum/arb' => ['arb', 'arbitrum'],
        'arbitrum/dai' => ['dai', 'arbitrum'],
        'arbitrum/link' => ['link', 'arbitrum'],
        'arbitrum/pepe' => ['pepe', 'arbitrum'],
        'arbitrum/pyusd' => ['pyusd', 'arbitrum'],
        'arbitrum/usdc.e' => ['usdc.e', 'arbitrum'],
        'optimism/eth' => ['eth', 'optimism'],
        'optimism/usdc' => ['usdc', 'optimism'],
        'optimism/usdc.e' => ['usdc.e', 'optimism'],
        'optimism/usdt' => ['usdt', 'optimism'],
        'optimism/usdt0' => ['usdt0', 'optimism'],
        'optimism/dai' => ['dai', 'optimism'],
        'optimism/link' => ['link', 'optimism'],
        'optimism/op' => ['op', 'optimism'],
        'avax-c/avax' => ['avax', 'avalanche'],
        'avax-c/usdc' => ['usdc', 'avalanche'],
        'avax-c/usdc.e' => ['usdc.e', 'avalanche'],
        'avax-c/usdt' => ['usdt', 'avalanche'],
        'avax-c/wavax' => ['wavax', 'avalanche'],
        'avax-c/weth.e' => ['weth.e', 'avalanche'],
        'trx' => ['trx', 'tron'],
        'trc20/btc' => ['btc', 'tron'],
        'trc20/tusd' => ['tusd', 'tron'],
        'trc20/usdd' => ['usdd', 'tron'],
        'trc20/usdt' => ['usdt', 'tron'],
        'btc' => ['btc', 'bitcoin'],
        'ltc' => ['ltc', 'litecoin'],
        'bch' => ['bch', 'bitcoincash'],
        'doge' => ['doge', 'dogecoin'],
        'sol/sol' => ['sol', 'solana'],
        'sol/usdc' => ['usdc', 'solana'],
        'sol/usdt' => ['usdt', 'solana'],
        'sol/eurc' => ['eurc', 'solana'],
        'sol/wbtc' => ['wbtc', 'solana'],
        'sol/cbbtc' => ['cbbtc', 'solana'],
        'sol/weth' => ['weth', 'solana'],
        'sol/trump' => ['trump', 'solana'],
        'sol/hnt' => ['hnt', 'solana'],
        'sol/wusdt' => ['wusdt', 'solana'],
    ];

    /**
     * The v2 assets of a comma-separated ticker list, null when one ticker is unknown.
     *
     * @param string $coins
     * @return array<int,array{asset:string,network:string}>|null
     */
    public static function fromCoins(string $coins): ?array
    {
        $assets = [];
        foreach ($coins === '' ? [] : explode(',', $coins) as $ticker) {
            if (!isset(self::BY_TICKER[$ticker])) {
                return null;
            }
            [$asset, $network] = self::BY_TICKER[$ticker];
            $assets[] = ['asset' => $asset, 'network' => $network];
        }
        return $assets;
    }
}
