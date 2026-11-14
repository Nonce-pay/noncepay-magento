define([
    'uiComponent',
    'Magento_Checkout/js/model/payment/renderer-list'
], function (Component, rendererList) {
    'use strict';

    rendererList.push({
        type: 'noncepay',
        component: 'NoncePay_Payment/js/view/payment/method-renderer/noncepay'
    });

    return Component.extend({});
});
