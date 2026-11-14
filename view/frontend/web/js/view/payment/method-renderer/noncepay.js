define([
    'Magento_Checkout/js/view/payment/default'
], function (Component) {
    'use strict';

    return Component.extend({
        defaults: {
            template: 'NoncePay_Payment/payment/noncepay',
            redirectAfterPlaceOrder: false
        },

        /**
         * @returns {String}
         */
        getDescription: function () {
            return window.checkoutConfig.payment.noncepay.description;
        },

        /**
         * The order is placed in pending payment: send the customer to its NoncePay payment page.
         */
        afterPlaceOrder: function () {
            window.location.replace(window.checkoutConfig.payment.noncepay.redirectUrl);
        }
    });
});
