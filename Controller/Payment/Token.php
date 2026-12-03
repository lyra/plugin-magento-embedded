<?php
/**
 * Copyright © Lyra Network.
 * This file is part of Sogecommerce plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */

namespace Lyranetwork\SogecommerceEmbedded\Controller\Payment;

use Lyranetwork\SogecommerceEmbedded\Helper\Data;
use Lyranetwork\SogecommerceEmbedded\Model\Api\Form\Api as SogecommerceApi;

use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\DataObject;

/**
 * Controller for AJAX operations related to the embedded payment form
 * (form token retrieval/refresh, restore cart, utility endpoints).
 */
class Token extends Action
{
    const REFRESH_TOKEN = 'refresh_token';
    const GET_TOKEN = 'get_token';
    const RESTORE_CART = 'restore_cart';
    const GET_TOKEN_AMOUNT_IN_CENTS = 'get_token_amount_in_cents';

    /**
     * @var \Magento\Framework\Data\Form\FormKey\Validator
     */
    private $formKeyValidator;

    /**
     * @var \Magento\Framework\Controller\Result\JsonFactory
     */
    private $resultJsonFactory;

    /**
     * @var \Lyranetwork\SogecommerceEmbedded\Helper\Data
     */
    private $dataHelper;

    /**
     * @var \Lyranetwork\SogecommerceEmbedded\Model\PaymentMethod
     */
    private $paymentMethod;

    /**
     * @var \Magento\Quote\Api\CartRepositoryInterface
     */
    private $quoteRepository;

    /**
     * @param Context $context Action context
     * @param \Magento\Framework\Data\Form\FormKey\Validator $formKeyValidator Form key validator
     * @param \Magento\Framework\Controller\Result\JsonFactory $resultJsonFactory JSON result factory
     * @param \Lyranetwork\SogecommerceEmbedded\Helper\Data $dataHelper Module data helper
     * @param \Lyranetwork\SogecommerceEmbedded\Model\PaymentMethod $paymentMethod Payment method service
     * @param \Magento\Quote\Api\CartRepositoryInterface $quoteRepository Quote repository
     */
    public function __construct(
        Context $context,
        \Magento\Framework\Data\Form\FormKey\Validator $formKeyValidator,
        \Magento\Framework\Controller\Result\JsonFactory $resultJsonFactory,
        \Lyranetwork\SogecommerceEmbedded\Helper\Data $dataHelper,
        \Lyranetwork\SogecommerceEmbedded\Model\PaymentMethod  $paymentMethod,
        \Magento\Quote\Api\CartRepositoryInterface $quoteRepository
    ) {
        parent::__construct($context);

        $this->formKeyValidator = $formKeyValidator;
        $this->resultJsonFactory = $resultJsonFactory;
        $this->dataHelper = $dataHelper;
        $this->paymentMethod = $paymentMethod;
        $this->quoteRepository = $quoteRepository;
    }

    /**
     * Handle AJAX operations for payment flow and return a JSON response.
     *
     * @return \Magento\Framework\Controller\Result\Json|null
     */
    public function execute()
    {
        $action = $this->getRequest()->getParam('sogecommerce_action');
        if (! $action) {
            return $this->ajaxErrorResponse(400, 'Missing action parameter.');
        }

        if (! $this->formKeyValidator->validate($this->getRequest()) || $this->expireAjax($action)) {
             return $this->ajaxErrorResponse(401, 'Session expired.');
        }

        $token = null;
        $checkout = $this->dataHelper->getCheckout();
        $result = $this->resultJsonFactory->create();

        switch ($action) {
            case self::REFRESH_TOKEN:
                // Refresh token from quote data.
                $quote = $this->dataHelper->getCheckoutQuote();
                $this->dataHelper->log("Updating form token for quote #{$quote->getId()}.");

                $token = $this->paymentMethod->getFormToken(true);
                if ($token) {
                    $this->dataHelper->log("Form token updated successfully for quote #{$quote->getId()}.");
                }

                break;

            case self::GET_TOKEN:
                // Create token from order data.
                $lastIncrementId = $checkout->getData(Data::LAST_REAL_ID);
                if ($lastIncrementId) {
                    $order = $this->dataHelper->getOrderByIncrementId($lastIncrementId);
                } else {
                    $orderId = $this->dataHelper->getCheckout()->getLastOrderId();
                    $order = $orderId ? $this->dataHelper->getOrderById($orderId) : null;
                }

                if (! $order) {
                    $this->dataHelper->log("No order to pay.");

                    break;
                }

                $token = $this->paymentMethod->getTokenForOrder($order);

                break;

            case self::RESTORE_CART:
                $lastIncrementId = $checkout->getData(Data::LAST_REAL_ID);
                if (! $lastIncrementId) {
                    return;
                }

                $order = $this->dataHelper->getOrderByIncrementId($lastIncrementId);
                $quote = $this->quoteRepository->get($order->getQuoteId());
                if ($quote->getId() && ! $quote->getIsActive()) {
                    $checkout->setData(Data::LAST_REAL_ID, null);

                    $this->dataHelper->log("Restore cart for order #{$order->getIncrementId()} to allow more payment attempts.");

                    $quote->setIsActive(true)->setReservedOrderId(null);
                    $this->quoteRepository->save($quote);

                    // To comply with Magento\Checkout\Model\Session::restoreQuote() method.
                    $checkout->replaceQuote($quote)->unsLastRealOrderId();
                    $this->_eventManager->dispatch('restore_quote', ['order' => $order, 'quote' => $quote]);
                }

                return;

            case self::GET_TOKEN_AMOUNT_IN_CENTS:
                $amount = $this->getRequest()->getParam('displayAmount');
                $currencyCode = $this->getRequest()->getParam('displayCurrency');
                $currency = $currencyCode ? SogecommerceApi::findCurrencyByAlphaCode($currencyCode) : null;
                if (! $currency) {
                    $currencyCode = $this->getRequest()->getParam('baseCurrency');
                    $currency = $currencyCode ? SogecommerceApi::findCurrencyByAlphaCode($currencyCode) : null;
                    $amount = $this->getRequest()->getParam('baseAmount');
                }

                if ($amount && $currency) {
                    $amountInCents = $currency->convertAmountToInteger($amount);

                    $data = new DataObject();
                    $data->setData('amountInCents', $amountInCents);

                    return $result->setData($data->getData());
                }

                break;

            default:
                break;
        }

        if (! $token) {
            return $this->ajaxErrorResponse();
        }

        $data = new DataObject();
        $data->setData('success', true);
        $data->setData('token', $token);

        return $result->setData($data->getData());
    }

    /**
     * Returns a JSON error response with appropriate HTTP status.
     *
     * @param int         $code    Optional HTTP error code (default: 400)
     * @param string|null $message Optional error message
     *
     * @return \Magento\Framework\Controller\Result\Json
     */
    private function ajaxErrorResponse($code = 400, $message = null)
    {
        $result = $this->resultJsonFactory->create();
        if ($message) {
            $result->setStatusHeader($code, '1.1', 'Bad request');
        } else {
            $result->setStatusHeader(500, '1.1', 'Internal server error');
        }

        $data = new DataObject();
        $data->setData('message', $message ?? __('An error has occurred during the payment process.'));

        return $result->setData($data->getData());
    }

    /**
     * Validate ajax request.
     *
     * @param string $action The action being performed (e.g. REFRESH_TOKEN)
     *
     * @return bool True when the AJAX request should be considered expired
     */
    protected function expireAjax($action): bool
    {
        if ($action == self::REFRESH_TOKEN) {
            $quote = $this->dataHelper->getCheckoutQuote();
            if (!$quote || ! $quote->hasItems() || $quote->getHasError() || ! $quote->validateMinimumAmount()) {
                return true;
            }
        }

        return false;
    }
}