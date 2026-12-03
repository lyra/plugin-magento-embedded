<?php
/**
 * Copyright © Lyra Network.
 * This file is part of Izipay plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */
namespace Lyranetwork\MicuentawebEmbedded\Controller\Processor;

use Lyranetwork\MicuentawebEmbedded\Helper\Data as DataHelper;
use Lyranetwork\MicuentawebEmbedded\Helper\Rest as RestHelper;
use Lyranetwork\MicuentawebEmbedded\Helper\Payment as PaymentHelper;
use Lyranetwork\MicuentawebEmbedded\Model\Api\Form\Api as MicuentawebApi;
use Lyranetwork\MicuentawebEmbedded\Model\ResponseException;

class ResponseProcessor
{
    /**
     * @var \Lyranetwork\MicuentawebEmbedded\Helper\Data
     */
    protected $dataHelper;

    /**
     * @var \Lyranetwork\MicuentawebEmbedded\Helper\Payment
     */
    protected $paymentHelper;

    /**
     * @var \Lyranetwork\MicuentawebEmbedded\Helper\Rest
     */
    protected $restHelper;

    /**
     * @param RestHelper $restHelper      REST API helper
     * @param DataHelper $dataHelper      Data helper
     * @param PaymentHelper $paymentHelper   Payment helper
     */
    public function __construct(
        RestHelper $restHelper,
        DataHelper $dataHelper,
        PaymentHelper $paymentHelper
    ) {
        $this->restHelper = $restHelper;
        $this->dataHelper = $dataHelper;
        $this->paymentHelper = $paymentHelper;
    }

    /**
     * Process the payment gateway return-to-shop response for a given order.
     *
     * Evaluates the payment status from the REST answer and determines whether
     * the order should be confirmed, cancelled, or treated as a failure.
     *
     * @param \Magento\Sales\Model\Order $order  The Magento sales order being processed
     * @param array<string, mixed>       $answer Decoded payment gateway REST answer
     *
     * @return array{case: int, warn: bool}
     *
     * @throws ResponseException When the payment result is inconsistent with the saved order state
     */
    public function execute(\Magento\Sales\Model\Order $order, array $answer): array
    {
        $this->dataHelper->log("Request authenticated for order #{$order->getIncrementId()}.");

        $paymentResult = RestHelper::getPaymentResult($answer);
        $transStatus = $paymentResult['status'];
        if ($order->getStatus() === 'pending_payment') {
            // Order waiting for payment.
            $this->dataHelper->log("Order #{$order->getIncrementId()} is waiting for payment.");

            if (MicuentawebApi::isAcceptedPayment($transStatus)) {
                $this->dataHelper->log("Payment for order #{$order->getIncrementId()} has been confirmed by client return !" .
                     " This means the notification URL did not work.", \Psr\Log\LogLevel::WARNING);

                // Save order and optionally create invoice.
                $this->paymentHelper->registerOrder($order, $answer);

                // Display success page.
                return [
                    'case' => PaymentHelper::SUCCESS,
                    'warn' => true // Notification URL warn in TEST mode.
                ];
            } else {
                $this->dataHelper->log("Payment for order #{$order->getIncrementId()} has failed.");

                // Cancel order.
                $this->paymentHelper->cancelOrder($order, $answer);

                // Redirect to cart page.
                $case = RestHelper::isCancelledPayment($paymentResult) ? PaymentHelper::CANCEL : PaymentHelper::FAILURE;

                return [
                    'case' => $case,
                    'warn' => false
                ];
            }
        } else {
            // Payment already processed.
            $this->dataHelper->log("Order #{$order->getIncrementId()} has already been processed.");

            $successStatuses = [
                'processing',
                'complete', // Virtual orders.
                'payment_review', // Pending payments.
                'micuentaweb_embedded_to_validate' // Payment will be OK after manual validation.
            ];

            if ($order->isCanceled() && MicuentawebApi::isAcceptedPayment($transStatus)) {
                $this->dataHelper->log("Payment for order #{$order->getIncrementId()} has been confirmed by client return !" .
                " This means the notification URL did not work.", \Psr\Log\LogLevel::WARNING);

                $this->paymentHelper->unCancelOrder($order, $answer);

                // Display success page.
                return [
                    'case' => PaymentHelper::SUCCESS,
                    'warn' => true // Notification URL warn in TEST mode.
                ];
            } elseif (MicuentawebApi::isAcceptedPayment($transStatus) && in_array($order->getStatus(), $successStatuses)) {
                $this->dataHelper->log("Order #{$order->getIncrementId()} is confirmed.");

                return [
                    'case' => PaymentHelper::SUCCESS,
                    'warn' => false
                ];
            } elseif ($order->isCanceled() && ! MicuentawebApi::isAcceptedPayment($transStatus)) {
                $this->dataHelper->log("Order #{$order->getIncrementId()} cancellation is confirmed.");

                $case = RestHelper::isCancelledPayment($paymentResult) ? PaymentHelper::CANCEL : PaymentHelper::FAILURE;
                return [
                    'case' => $case,
                    'warn' => false
                ];
            } else {
                // Error case, the payment result and the order status do not match.
                $msg = "Invalid payment result received for already saved order #{$order->getIncrementId()}.";
                $msg .= " Payment result: {$transStatus}, order status : {$order->getStatus()}.";

                throw new ResponseException($msg);
            }
        }
    }
}
