# Changelog

## 0.2.0

Uses NoncePay API v2; orders created before this version keep working.

- A new order gets a v2 checkout (`POST /v2/checkouts`) instead of a v1 payment link, with the order number in its
  metadata. The coins setting keeps its v1 tickers (`trc20/usdt`), sent as v2 assets (`usdt` on `tron`); `avax-c/…`
  tickers are now accepted.
- The order is captured on the signed `checkout.paid` event (`NoncePay-Signature`, RSA-SHA256 over the timestamp and
  the body, refused when more than 5 minutes old), with the same amount and tolerance checks as before. Payment and
  `checkout.expired` events are logged; an event for an unknown checkout is refused.
- Orders placed before 0.2.0 keep their v1 link: its `x-ca-signature` callbacks are still verified and captured as
  before, at the same callback URL.
- The return page finds the order by its success token, and accepts the `checkout_id` parameter.
- The public key comes from `/v2/public-key`.
- `setup:upgrade` adds an index on `noncepay_payment_link.success_token`.

## 0.1.1

- PHP 8.4 supported (Magento 2.4.8).

## 0.1.0

First release.

- "Pay with crypto" payment method for Magento 2.4.6+ checkout, through a NoncePay payment link and its hosted
  payment page.
- Orders placed in Pending Payment; one link per order, reused on reload, valid until shortly before Magento cancels
  the pending order.
- Signed callback (`x-ca-signature`, RSA-SHA256) invoices the order once, with the link id as transaction id, and
  moves it to Processing.
- Underpayment tolerance (0 to 1%), overpayments and late payments recorded as order comments; method hidden for
  currencies NoncePay does not price.
- English and French.
