<?php

declare(strict_types=1);

namespace NoncePay\Payment\Core;

/**
 * The signed NoncePay callback. Links are created with json=1, so the signature covers the raw body.
 *
 * Answers *ok* (HTTP 200) to every signed notification it has handled or can never handle, so NoncePay
 * stops retrying; anything else (bad signature, busy, an error) is retried by NoncePay.
 */
class Callback
{
    public const OK = [200, '*ok*'];
    public const PAYABLE_STATES = ['pending_payment', 'new'];

    /**
     * @param StoreInterface $store
     * @param ShopInterface $shop
     * @param PublicKey $key
     * @param int $now
     */
    public function __construct(
        private readonly StoreInterface $store,
        private readonly ShopInterface $shop,
        private readonly PublicKey $key,
        private readonly int $now
    ) {
    }

    /**
     * Handle one callback request.
     *
     * @param string $body
     * @param string $signature
     * @param array $query
     * @return array{0:int,1:string} HTTP status and body.
     */
    public function handle(string $body, string $signature, array $query): array
    {
        if (!$this->key->verify($body, $signature)) {
            $this->shop->log('Invalid signature', [
                'query' => self::scalars($query),
                'signature' => $signature === '' ? 'missing' : 'invalid',
            ], true);
            return [401, 'Bad signature'];
        }

        $fields = json_decode($body, true);
        if (!is_array($fields)) {
            $this->shop->log(
                'Unreadable callback',
                ['query' => self::scalars($query), 'body' => substr($body, 0, 500)],
                true
            );
            return self::OK;
        }
        $fields = self::scalars($fields);

        if (($fields['type'] ?? '') !== 'payment') {
            $this->shop->log('Deposit notification', array_merge(['query' => self::scalars($query)], $fields));
            return self::OK;
        }

        $linkId = (string) ($fields['link_id'] ?? '');
        $row = preg_match('/^[A-Za-z0-9-]{1,64}$/', $linkId) ? $this->store->findLink($linkId) : null;
        if ($row === null || ($fields['is_paid'] ?? '') !== '1') {
            $this->shop->log('Unknown link, ignored', $fields, true);
            return self::OK;
        }

        $orderId = (int) $row['order_id'];
        $lock = 'noncepay_order_' . $orderId;
        if (!$this->shop->lock($lock)) {
            return [503, 'Busy, retry later'];
        }
        try {
            return $this->settle($row, $fields, $orderId);
        } catch (\Throwable $e) {
            $this->shop->log('Error, NoncePay will retry', array_merge($fields, ['error' => $e->getMessage()]), true);
            return [503, 'Error, retry later'];
        } finally {
            $this->shop->unlock($lock);
        }
    }

    /**
     * Capture the order of a paid link, once, when the signed amount covers it.
     *
     * @param array $row
     * @param array $fields
     * @param int $orderId
     * @return array{0:int,1:string}
     */
    private function settle(array $row, array $fields, int $orderId): array
    {
        $linkId = (string) $row['link_id'];
        $amount = (string) $row['amount'];
        $currency = (string) $row['currency'];
        $log = array_merge(['order_id' => (string) $orderId], $fields);

        if ($this->shop->isCaptured($orderId, $linkId)) {
            $this->store->markPaid($linkId, $this->now, null);
            $this->shop->log('Duplicate, already captured', $log);
            return self::OK;
        }

        $value = Decimal::parse($fields['value'] ?? null);
        $paid = Decimal::parse($fields['paid_amount_fiat'] ?? null);
        $paidText = $fields['paid_amount_fiat'] ?? '?';
        $sameLink = $value !== null && Decimal::cmp($value, $amount) === 0
            && strtoupper((string) ($fields['currency'] ?? '')) === strtoupper($currency);
        if (!$sameLink) {
            $this->shop->comment($orderId, [[
                'NoncePay: payment link %1 was reported paid for %2 %3, but the order link is %4 %5. '
                . 'The order was left pending: check the payment in your wallet.',
                [$linkId, $fields['value'] ?? '?', $fields['currency'] ?? '?', $amount, $currency],
            ]]);
            $this->shop->log('Amount mismatch, review manually', $log, true);
            return self::OK;
        }
        if ($paid === null || !Decimal::covers($paid, $amount, (string) $row['tolerance'])) {
            $this->shop->comment($orderId, [[
                'NoncePay: payment link %1 received %2 %3, short of %4 %5 beyond the tolerance. '
                . 'The order was left pending: check the payment in your wallet.',
                [$linkId, $paidText, $currency, $amount, $currency],
            ]]);
            $this->shop->log('Underpaid beyond the tolerance, review manually', $log, true);
            return self::OK;
        }

        $state = $this->shop->orderState($orderId);
        if ($state === null) {
            $this->store->markPaid($linkId, $this->now, $paid);
            $this->shop->log('Paid link on a missing order, review manually', $log, true);
            return self::OK;
        }
        if (!in_array($state, self::PAYABLE_STATES, true)) {
            $this->store->markPaid($linkId, $this->now, $paid);
            $this->shop->comment($orderId, [[
                'NoncePay: payment link %1 was paid (%2 %3, transactions %4) but the order is %5. '
                . 'The funds are in your wallet: review the order manually.',
                [$linkId, $paid, $currency, $fields['txids'] ?? '', $state],
            ]]);
            $this->shop->log('Paid link on a ' . $state . ' order, review manually', $log, true);
            return self::OK;
        }

        $note = [[
            'NoncePay: payment link %1 paid, %2 %3 received in %4 (transactions %5).',
            [$linkId, $paid, $currency, $fields['paid_coin'] ?? '', $fields['txids'] ?? ''],
        ]];
        $difference = Decimal::cmp($paid, $amount);
        if ($difference > 0) {
            $note[] = ['Overpaid by %1 %2.', [Decimal::sub($paid, $amount), $currency]];
        } elseif ($difference < 0) {
            $note[] = [
                'Underpaid by %1 %2, within the %3% tolerance.',
                [Decimal::sub($amount, $paid), $currency, (string) $row['tolerance']],
            ];
        }
        $this->shop->capture($orderId, $linkId, $note);
        $this->store->markPaid($linkId, $this->now, $paid);
        $this->shop->log('Success', $log);
        return self::OK;
    }

    /**
     * Only string fields, so nothing nested or odd reaches the log or the checks.
     *
     * @param array $fields
     * @return array<string,string>
     */
    private static function scalars(array $fields): array
    {
        $out = [];
        foreach ($fields as $key => $value) {
            if (is_scalar($value)) {
                $out[(string) $key] = substr((string) $value, 0, 2000);
            }
        }
        return $out;
    }
}
