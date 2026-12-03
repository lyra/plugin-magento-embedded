/**
 * Copyright © Lyra Network.
 * This file is part of Payty plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */

define(
    [
        'uiComponent',
        'Magento_Checkout/js/model/payment/renderer-list',
        'Magento_Checkout/js/view/payment/default'
    ],
    function (
        Component,
        rendererList
    ) {
        'use strict';
        rendererList.push(
            {
                type: 'payty_embedded',
                component: 'Lyranetwork_PaytyEmbedded/js/view/payment/method-renderer/payty-embedded'
            }
        );

        return Component.extend({});
    }
);