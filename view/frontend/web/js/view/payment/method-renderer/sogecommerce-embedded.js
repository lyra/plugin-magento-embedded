/**
 * Copyright © Lyra Network.
 * This file is part of Sogecommerce plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */

define(
    [
        'Magento_Checkout/js/view/payment/default',
        'jquery',
        'Magento_Checkout/js/action/get-totals',
        'Magento_Checkout/js/model/quote',
        'Magento_Checkout/js/model/full-screen-loader',
        'mage/storage',
        'mage/url',
        'Magento_Checkout/js/model/payment/additional-validators',
        'Magento_Customer/js/customer-data'
    ],
    function (
        Component,
        $,
        getTotalsAction,
        quote,
        fullScreenLoader,
        storage,
        url,
        additionalValidators,
        customerData
    ) {
        'use strict';

        let CAN_REFRESH_TOKEN = true; // Token can be refreshed.
        let PLACE_ORDER = true; // An order can be placed (created).
        let IS_VALID = false;
        let SHOW_ERROR = false; // Show error message.
        let PAYMENT_METHOD = 'CARDS';

        const ERROR_MESSAGES = {
            fr: {
                PSP_999: 'Une erreur est survenue durant le processus de paiement.'
            },

            en: {
                PSP_999: 'An error has occurred during the payment process.'
            },

            de: {
                PSP_999: 'Ein Fehler ist während dem Zahlungsvorgang unterlaufen.'
            },

            es: {
                PSP_999: 'Ocurrió un error en el proceso de pago.'
            },

            pt: {
                PSP_999: 'Ocorreu um erro no processo de pagamento.'
            }
        };

        return Component.extend({
            defaults: {
                template: 'Lyranetwork_SogecommerceEmbedded/payment/sogecommerce-embedded',
                payload: null,
                redirectAfterPlaceOrder: false
            },

            getTitle: function () {
                return window.checkoutConfig.payment[this.item.method].title;
            },

            getModuleLogo: function () {
                return window.checkoutConfig.payment[this.item.method].moduleLogo || null;
            },

            getLanguage: function () {
                return window.checkoutConfig.payment[this.item.method].language || null;
            },

            getFormToken: function () {
                return window.checkoutConfig.payment[this.item.method].formToken || null;
            },

            getErrorMessage: function () {
                return window.checkoutConfig.payment[this.item.method].errorMessage || null;
            },

            initEmbeddedEvents: function () {
                const me = this;

                // Workaround to fix Magento bug: update order summary when modifying minicart.
                $(document).on('ajax:updateCartItemQty ajax:removeFromCart', function () {
                    me.payload = null;
                    getTotalsAction([]);
                });

                // Update embedded form token if billing address has changed.
                quote.billingAddress.subscribe(function (address) {
                    if (address == null) {
                        // Address has not been saved yet.
                        return;
                    }

                    me.checkPayload();
                });

                // Update embedded form token if quote amount has changed.
                quote.totals.subscribe(function (totals) {
                    if (totals == null) {
                        // Order has already been placed.
                        return;
                    }

                    me.checkPayload();
                });

                require(['krypton'], function (KR) {
                    if (me.getFormToken() == null) {
                        return;
                    }

                    $('#sogecommerce_embedded_message').html('').hide();

                    let formConfig = window.checkoutConfig.payment.sogecommerce_embedded.formConfig;
                    formConfig.formToken = me.getFormToken();

                    KR.setFormConfig(formConfig).then(
                        function (v) {
                            KR = v.KR;

                            KR.onError(function (e) {
                                return me.manageError(e);
                            });

                            KR.onFormReady(() => {
                                KR.smartForm.onClick((data) => {
                                    PAYMENT_METHOD = data.paymentMethod;

                                    return me.createOrder();
                                });
                            });
                        }
                    )
                });
            },

            createOrder: function () {
                const me = this;

                let formToken = me.getFormToken();
                let validateForm = formToken && (PAYMENT_METHOD === 'CARDS');
                if (PLACE_ORDER === true) {
                    if (validateForm && !IS_VALID) {
                        // Let's check credit card form validity.
                        KR.validateForm().then(function (v) {
                            IS_VALID = true;
                            me.placeOrder();

                            return false;
                        }).catch(function (v) {
                            IS_VALID = false;
                            const result = v.result;

                            return result.doOnError();
                        });
                    } else {
                        me.placeOrder();
                    }

                    return false;
                } else if (PLACE_ORDER === false) {
                    if (SHOW_ERROR) {
                        SHOW_ERROR = false;

                        return false;
                    }

                    if (!me.validate() || !additionalValidators.validate() || me.isPlaceOrderActionAllowed() === false) {
                        return false;
                    }

                    return true;
                }

                return false;
            },

            afterPlaceOrder: function () {
                const me = this;

                if (me.getFormToken()) {
                    fullScreenLoader.startLoader();
                    me.isPlaceOrderActionAllowed(false);

                    (async () => {
                        await me.setToken().then(function () {
                            PLACE_ORDER = false;
                        }).catch(function (e) {
                            me.showErrorMessage()
                        });
                    })().catch(e => function () {
                        me.showErrorMessage();
                    });
                } else {
                    me._super();
                }
            },

            checkPayload: function () {
                if (!CAN_REFRESH_TOKEN) {
                    return;
                }

                if ($('#sogecommerce_embedded').length === 0) {
                    return;
                }

                if (!quote.paymentMethod() || !quote.paymentMethod().hasOwnProperty('method') || quote.paymentMethod().method !== 'sogecommerce_embedded') {
                    // Not our payment method, do not refresh.
                    return;
                }

                const me = this;
                const newPayload = me.getPayload();
                if (me.payload && (me.payload === newPayload)) {
                    // Check if form token amount is up to date.
                    const totals = quote.getTotals()();
                    if (totals && (totals['base_grand_total'] !== 0) && (typeof (KR_RAW_DNA) !== 'undefined')) {
                        me.checkTokenAmount(totals['grand_total'], totals['quote_currency_code'], totals['base_grand_total'], totals['base_currency_code'], KR_RAW_DNA.amount);
                    }

                    return;
                }

                me.payload = newPayload;
                me.refreshToken();
            },

            checkTokenAmount: function (displayAmount, displayCurrency, baseAmount, baseCurrency, krAmount) {
                const me = this;

                storage.post(
                    url.build('sogecommerce_embedded/payment/token?sogecommerce_action=get_token_amount_in_cents' + '&displayAmount=' + displayAmount + '&displayCurrency=' + displayCurrency + '&baseAmount=' + baseAmount + '&baseCurrency=' + baseCurrency + '&form_key=' + $.mage.cookies.get('form_key'))
                ).done(function (response) {
                    if (response.amountInCents && krAmount && response.amountInCents !== krAmount) {
                        // Refresh token since the amount in the embedded form is not up to date.
                        me.refreshToken();
                    }
                });
            },

            getPayload: function () {
                const me = this;

                return JSON.stringify({
                    cartId: quote.getQuoteId(),
                    totals: quote.getTotals(),
                    shippingAddress: quote.shippingAddress(),
                    shippingMethod: quote.shippingMethod(),
                    billingAddress: quote.billingAddress(),
                    paymentMethod: quote.paymentMethod(),
                    paymentData: me.getData()
                });
            },

            getData: function () {
                let data = this._super();

                return $.extend(true, data, {
                    'additional_data': {}
                });
            },

            refreshToken: function () {
                const me = this;
                CAN_REFRESH_TOKEN = false;
                fullScreenLoader.startLoader();

                storage.post(
                    url.build('sogecommerce_embedded/payment/token?sogecommerce_action=refresh_token&form_key=' + $.mage.cookies.get('form_key'))
                ).done(function (response) {
                    if (response.token) {
                        $('#sogecommerce_embedded_message').html('').hide();
                        window.checkoutConfig.payment.sogecommerce_embedded.formToken = response.token;

                        let formConfig = window.checkoutConfig.payment.sogecommerce_embedded.formConfig;
                        formConfig.formToken = response.token;

                        KR.setFormConfig(formConfig).then(
                            function (v) {
                                // Cart has changed, a new order will be placed.
                                PLACE_ORDER = true;
                                CAN_REFRESH_TOKEN = true;
                            }
                        );
                    } else {
                        // Should not happen, this case is managed by failure callback.
                        console.log('Empty form token returned by refresh.');
                    }

                    fullScreenLoader.stopLoader();
                }).fail(function (response) {
                    fullScreenLoader.stopLoader();
                    me.isPlaceOrderActionAllowed(true);
                });
            },

            setToken: function () {
                const me = this;

                return new Promise((resolve, reject) => {
                    storage.post(
                        url.build('sogecommerce_embedded/payment/token?sogecommerce_action=get_token&form_key=' + $.mage.cookies.get('form_key'))
                    ).done(function (response) {
                        if (response.token) {
                            KR.setFormConfig({
                                formToken: response.token,
                                language: me.getLanguage(),
                            }).then(
                                function (v) {
                                    resolve(response);
                                    let KR = v.KR;

                                    KR.onError(function (e) {
                                        return me.manageError(e);
                                    });

                                    KR.onSubmit(function (e) {
                                        customerData.invalidate(['cart']);
                                        return true;
                                    });

                                    fullScreenLoader.stopLoader();
                                    me.isPlaceOrderActionAllowed(false);

                                    if (PAYMENT_METHOD === 'CARDS') {
                                        KR.submit();
                                    } else {
                                        KR.openPaymentMethod(PAYMENT_METHOD);
                                    }
                                }
                            ).catch(function (e) {
                                reject()
                            });
                        } else {
                            // Should not happen, this case is managed by failure callback.
                            console.log('Empty form token returned.');
                            reject(response)
                        }
                    }).fail(function (response) {
                        fullScreenLoader.stopLoader();
                        me.isPlaceOrderActionAllowed(true);
                        reject(response)
                    });
                });
            },

            restoreCart: function () {
                if (SHOW_ERROR || !PLACE_ORDER) {
                    storage.post(
                        url.build('sogecommerce_embedded/payment/token?sogecommerce_action=restore_cart&form_key=' + $.mage.cookies.get('form_key'))
                    ).done(function (response) {
                        console.log('Cart restored.');
                    }).fail(function (response) {
                        console.log('Cart could not be restored.');
                    });
                }
            },

            showErrorMessage: function () {
                const me = this;
                me.manageError();

                SHOW_ERROR = true;

                const html = '<div id="sogecommerce_embedded_message" style="margin-bottom: 25px; width: 100%; background: #fae5e5; color: #e02b27; padding: 12px 0px 12px 25px; font-size: 1.3rem;">'
                    + '<span>' + ERROR_MESSAGES[me.getLanguage()]["PSP_999"] + '</span></div>';

                $('#sogecommerce_embedded_message').html(html);
            },

            manageError: function (e) {
                const me = this;
                me.restoreCart();

                fullScreenLoader.stopLoader();
                me.isPlaceOrderActionAllowed(true);

                return true;
            },
        });
    }
);
