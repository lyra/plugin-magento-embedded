<?php
/**
 * Copyright © Lyra Network.
 * This file is part of Systempay plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */

namespace Lyranetwork\SystempayEmbedded\Model\Payment;

use Lyranetwork\SystempayEmbedded\Helper\Data;

use Magento\Checkout\Model\ConfigProviderInterface;
use Magento\Payment\Helper\Data as PaymentHelper;

/**
 * Config provider for Systempay Embedded payment method.
 *
 * Supplies checkout UI components with dynamic configuration such as form token,
 * form configuration, and language.
 */
class ConfigProvider implements ConfigProviderInterface
{
    /**
     * Payment method code.
     *
     * @var string
     */
    protected $methodCode = Data::METHOD_CODE;

    /**
     * Latest retrieved form token, or false if not available.
     *
     * @var string|false
     */
    protected $formToken = false;

    /**
     * Payment method instance.
     *
     * @var \Lyranetwork\SystempayEmbedded\Model\PaymentMethod
     */
    protected $method;

    /**
     * Module helper used for configuration and logging.
     *
     * @var \Lyranetwork\SystempayEmbedded\Helper\Data
     */
    private $dataHelper;

    /**
     * @param \Magento\Payment\Helper\Data $paymentHelper Payment helper to resolve method instance
     * @param \Lyranetwork\SystempayEmbedded\Helper\Data $dataHelper Module data helper
     */
    public function __construct(
        \Magento\Payment\Helper\Data $paymentHelper,
        \Lyranetwork\SystempayEmbedded\Helper\Data $dataHelper
    ) {
        $this->method = $paymentHelper->getMethodInstance($this->methodCode);
        $this->dataHelper = $dataHelper;
    }

    /**
     * {@inheritdoc}
     *
     * @return array<string,mixed>
     */
    public function getConfig()
    {
        $config = [];
        $activeModel = $this->dataHelper->getActiveModel();

        $quote = $this->dataHelper->getCheckoutQuote();
        if ($this->method->isAvailable($quote)) {
            $errorMessage = '';
            $this->formToken = $this->method->getFormToken();

            if (! $this->formToken) {
                $isTest = $this->dataHelper->getContextMode() == 'TEST';

                if ($isTest && ($msg = $quote->getPayment()->getAdditionalInformation(\Lyranetwork\SystempayEmbedded\Helper\Payment::REST_ERROR_MESSAGE))) {
                    $errorMessage = $msg . __(' Please consult the documentation for more details.');
                } else {
                    $errorMessage = __('Something went wrong while processing your payment request. Please try again later.');
                }
            }

            $config['payment'][$this->methodCode]['errorMessage'] = $errorMessage;
        }

        $config['payment'][$this->methodCode]['formToken'] = $this->formToken;
        $config['payment'][$this->methodCode]['formConfig'] = $activeModel['formConfig'] ?? null;
        $config['payment'][$this->methodCode]['language'] = $this->dataHelper->getLanguage();

        $config['payment'][$this->methodCode]['title'] = $activeModel['cmsConfig']['cmsPaymentMethodLabel'][$this->dataHelper->getLocale()] ?? 'Payment by card';
        $config['payment'][$this->methodCode]['moduleLogo'] = $this->dataHelper->getLogoImageSrc('module-logo.png');

        return $config;
    }
}