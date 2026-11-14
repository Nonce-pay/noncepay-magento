# Changelog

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
