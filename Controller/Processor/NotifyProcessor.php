<?php
/**
 * Copyright © Lyra Network.
 * This file is part of Sogecommerce plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */
namespace Lyranetwork\SogecommerceEmbedded\Controller\Processor;

use Lyranetwork\SogecommerceEmbedded\Helper\Data as DataHelper;
use Lyranetwork\SogecommerceEmbedded\Helper\Rest as RestHelper;
use Lyranetwork\SogecommerceEmbedded\Helper\Payment as PaymentHelper;
use Lyranetwork\SogecommerceEmbedded\Model\Api\Form\Api as SogecommerceApi;

class NotifyProcessor
{
    /**
     * @var DataHelper
     */
    private $dataHelper;

    /**
     * @var RestHelper
     */
    private $restHelper;

    /**
     * @var PaymentHelper
     */
    private $paymentHelper;

    /**
     * @param DataHelper    $dataHelper    Module data helper
     * @param RestHelper    $restHelper    REST API helper
     * @param PaymentHelper $paymentHelper Payment helper
     */
    public function __construct(
        DataHelper $dataHelper,
        RestHelper $restHelper,
        PaymentHelper $paymentHelper
    ) {
        $this->dataHelper = $dataHelper;
        $this->restHelper = $restHelper;
        $this->paymentHelper = $paymentHelper;
    }

    /**
     * Process the IPN notification for a given order and return a result key.
     *
     * Evaluates the payment status from the REST answer and determines the
     * appropriate gateway response string.
     *
     * @param \Magento\Sales\Model\Order $order  The Magento sales order being processed
     * @param array<string, mixed>       $answer Decoded payment gateway REST answer
     *
     * @return string Gateway result key (e.g. 'payment_ok', 'payment_ko', 'payment_ok_already_done', …)
     */
    public function execute($order, $answer)
    {
        $this->dataHelper->log("Request authenticated for order #{$order->getIncrementId()}.");

        $reviewStatuses = [
            'payment_review',
            'sogecommerce_embedded_to_validate'
        ];

        $orderCycle = $answer['orderCycle'] ?? '';
        $paymentResult = RestHelper::getPaymentResult($answer);
        $transactionStatus = $paymentResult['status'];
        $orderStatus = $order->getStatus();
        if ($orderStatus === 'pending_payment' || in_array($orderStatus, $reviewStatuses)) {
            $this->dataHelper->log("Order #{$order->getIncrementId()} is waiting for payment.");

            if (SogecommerceApi::isAcceptedPayment($transactionStatus)) {
                $this->dataHelper->log("Payment for order #{$order->getIncrementId()} has been confirmed by notification URL.");

                $stateObject = $this->paymentHelper->nextOrderState($order, $paymentResult);
                $isPendingPayment = SogecommerceApi::isPendingPayment($transactionStatus);
                if ($orderStatus === $stateObject->getStatus()) {
                    // Payment status is unchanged display notification url confirmation message.
                    return $isPendingPayment ? 'payment_pending_already_done' : 'payment_ok_already_done';
                } else {
                    // Save order and optionally create invoice.
                    $this->paymentHelper->registerOrder($order, $answer);

                    // Display notification URL confirmation message.
                    return $isPendingPayment ? 'payment_pending' : 'payment_ok';
                }
            } else {
                if ($orderCycle !== 'CLOSED') {
                    $this->dataHelper->log("Payment is not accepted but buyer can try to re-order. Do not process order at this time.
                        Order ID: #{$order->getIncrementId()}.");

                    return 'payment_ko_bis';
                }

                $this->dataHelper->log("Payment for order #{$order->getIncrementId()} has been invalidated by notification URL.");

                // Cancel order.
                $this->paymentHelper->cancelOrder($order, $answer);

                // Display notification URL failure message.
                return 'payment_ko';
            }
        } else {
            if (RestHelper::isAbandonedPayment($transactionStatus) && ($orderCycle !== 'CLOSED')) {
                $this->dataHelper->log("Abandoned or Expired payment but order cycle is not closed, IPN will be ignored.");

                return 'abandoned_ignored';
            }

            // Payment already processed.
            $successStatuses = [
                'processing',
                'complete' // Case of virtual orders.
            ];

            if ($order->isCanceled() && SogecommerceApi::isAcceptedPayment($transactionStatus)) {
                $this->paymentHelper->unCancelOrder($order, $answer);

                // Display notification URL confirmation message.
                return SogecommerceApi::isPendingPayment($transactionStatus) ? 'payment_pending' : 'payment_ok';
            } elseif (SogecommerceApi::isAcceptedPayment($transactionStatus) && in_array($order->getStatus(), $successStatuses)) {
                $this->dataHelper->log("Order #{$order->getIncrementId()} is confirmed.");

                if ($paymentResult['operationType'] === 'CREDIT') {
                    $this->paymentHelper->createRefundTransaction($order->getPayment(), $paymentResult, true);
                } else {
                    // Update transaction info.
                    $this->paymentHelper->updatePaymentInfo($order, $answer);
                }

                $this->dataHelper->log("Saving confirmed order #{$order->getIncrementId()}.");

                $order->save();

                $this->dataHelper->log("Confirmed order #{$order->getIncrementId()} has been saved.");

                $this->paymentHelper->updateTotalPaidAmount($order, $answer);

                return 'payment_ok_already_done';
            } elseif ($order->isCanceled() && ! SogecommerceApi::isAcceptedPayment($transactionStatus)) {
                $this->dataHelper->log("Order #{$order->getIncrementId()} cancellation is confirmed.");

                return 'payment_ko_already_done';
            } else {
                // Error case, the payment result and the order status do not match.
                $msg = "Invalid payment result received for already saved order #{$order->getIncrementId()}.";
                $msg .= " Payment result: {$paymentResult['status']}, order status : {$order->getStatus()}.";
                $this->dataHelper->log($msg, \Psr\Log\LogLevel::ERROR);

                return 'payment_ko_on_order_ok';
            }
        }
    }
}