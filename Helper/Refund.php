<?php

/**
 * Copyright © Lyra Network and contributors.
 * This file is part of Sogecommerce plugin for Magento. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @author    Geoffrey Crofte, Alsacréations (https://www.alsacreations.fr/)
 * @copyright Lyra Network and contributors
 * @license   http://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License (GPL v2)
 */
namespace Lyranetwork\SogecommerceEmbedded\Helper;

use Lyranetwork\SogecommerceEmbedded\Model\Api\Form\Api as SogecommerceApi;
use Lyranetwork\SogecommerceEmbedded\Helper\Rest as RestHelper;
use Lyranetwork\SogecommerceEmbedded\Model\Api\Refund\WsException;

class Refund implements \Lyranetwork\SogecommerceEmbedded\Model\Api\Refund\Processor
{
    /**
     * @var \Lyranetwork\SogecommerceEmbedded\Helper\Data
     */
    protected $dataHelper;

    /**
     * @var \Lyranetwork\SogecommerceEmbedded\Helper\Payment
     */
    protected $paymentHelper;

    /**
     * @var \Magento\Framework\Message\ManagerInterface
     */
    protected $messageManager;

    /**
     * @var \Magento\Sales\Model\Order\Payment
     */
    protected $payment;

    /**
     * @var \Magento\Sales\Model\ResourceModel\Order\Payment\Transaction\CollectionFactory
     */
    protected $collectionFactory;

    /**
     * @param \Lyranetwork\SogecommerceEmbedded\Helper\Data $dataHelper
     * @param \Lyranetwork\SogecommerceEmbedded\Helper\Payment $paymentHelper
     * @param \Magento\Sales\Model\ResourceModel\Order\Payment\Transaction\CollectionFactory $collectionFactory
     * @param \Magento\Framework\Message\ManagerInterface $messageManager
     */
    public function __construct(
        \Lyranetwork\SogecommerceEmbedded\Helper\Data $dataHelper,
        \Lyranetwork\SogecommerceEmbedded\Helper\Payment $paymentHelper,
        \Magento\Sales\Model\ResourceModel\Order\Payment\Transaction\CollectionFactory $collectionFactory,
        \Magento\Framework\Message\ManagerInterface $messageManager
    ) {
        $this->dataHelper = $dataHelper;
        $this->paymentHelper = $paymentHelper;
        $this->collectionFactory = $collectionFactory;
        $this->messageManager = $messageManager;
    }

    /**
     * Bind the Magento payment object to this helper for use during refund processing.
     *
     * @param \Magento\Sales\Model\Order\Payment $payment The payment object to bind
     *
     * @return $this
     */
    public function setPayment($payment)
    {
        $this->payment = $payment;

        return $this;
    }

    /**
     * Action to do in case of error during refund process.
     *
     * @param int|string $errorCode Error code returned by the refund API
     * @param string     $message   Human-readable error message
     *
     * @return void
     */
    public function doOnError($errorCode, $message)
    {
        $this->messageManager->addWarningMessage($message);
    }

    /**
     * Action to do after successful refund process.
     *
     * Handles the three possible operation types: actual refund, cancellation,
     * and split-payment update (frac_update).
     *
     * @param array<string, mixed> $operationResponse Decoded REST API operation response
     * @param string               $operationType     Operation type: 'refund', 'cancel', or 'frac_update'
     *
     * @return void
     */
    public function doOnSuccess($operationResponse, $operationType)
    {
        $orderId = $operationResponse['orderDetails']['orderId'];
        $order = $this->dataHelper->getOrderByIncrementId($orderId);

        if ($operationType == 'refund') { // Actual refund.
            $refundResult = RestHelper::getPaymentResult($operationResponse);
            $this->paymentHelper->createRefundTransaction($this->payment, $refundResult);
        } elseif ($operationType == 'cancel') { // Cancellation.
            $order->cancel();
        } elseif ($operationType == 'frac_update') { // Split payment.
            $currency = SogecommerceApi::findCurrencyByAlphaCode($order->getOrderCurrencyCode());

            $transRefundAmount = 0;
            $transRefundedAmount = 0;
            if ($currency) {
                if (isset($operationResponse['amount']) && $operationResponse['amount']) {
                    $transRefundAmount = round($currency->convertAmountToFloat($operationResponse['amount']), $currency->getDecimals());
                }

                if (isset($operationResponse['refundedAmount']) && $operationResponse['refundedAmount']) {
                    $transRefundedAmount = round($currency->convertAmountToFloat($operationResponse['refundedAmount']), $currency->getDecimals());
                }
            }

            $orderRefundedAmount = $order->getTotalRefunded() ?: 0;
            if ($transRefundedAmount > $orderRefundedAmount) {
                // The amount refund situation is not up to date.
                $refundTransactions = $this->getOrderRefundTransactions($orderId);
                $boRefundedTransactions = $operationResponse['refundTransactions'];
                $leftOutTransactions = [];
                $leftOutTransactionsAmount = [];
                $totalLeftOutAmount = 0;

                // Check the left out transactions and create them.
                foreach ($boRefundedTransactions as $key => $trans) {
                    if ($trans['uuid'] && ! array_key_exists($trans['uuid'], $refundTransactions)) {
                        $leftOutTransactions[$trans['uuid']] = $trans;
                        $transAmount = round($currency->convertAmountToFloat($trans['amount']), $currency->getDecimals());
                        $leftOutTransactionsAmount[$trans['uuid']] = $transAmount;
                        $totalLeftOutAmount += $transAmount;
                    }
                }

                if (! empty($leftOutTransactionsAmount)) {
                    if ($transRefundAmount == $totalLeftOutAmount) {
                        // One or more missing transactions in Magento, let the refund go through and create necessary refund transaction.
                        foreach ($leftOutTransactionsAmount as $key => $trans) {
                            $refundResult = RestHelper::getPaymentResult($leftOutTransactions[$key]);
                            $this->paymentHelper->createRefundTransaction($this->payment, $refundResult);
                        }
                    } else {
                        if (($trsUuid = array_search($transRefundAmount, $leftOutTransactionsAmount)) !== false) {
                            // The refund amount equals one of the unregistered transactions, let the refund go through and create necessary refund transaction.
                            $refundResult = RestHelper::getPaymentResult($leftOutTransactions[$trsUuid]);
                            $this->paymentHelper->createRefundTransaction($this->payment, $refundResult);
                        } else {
                            // The amount of refund requested doesn't correspond to any refund transaction in merchant BO.
                            throw new \Exception(__('The requested refund amount does not correspond to any refund transaction in the Sogecommerce Back Office.'));
                        }
                    }
                } else {
                    // All transactions are created in Magento, it's just the order info that is not up to date, the merchant should do an offline refund just like a normal refund.
                    throw new \Exception(__('Refund of split payment is already done in Sogecommerce Back Office. Please, consider making an offline refund in Magento.'));
                }
            } else {
                // Order already up to date, it's a new request of refund.
                throw new \Exception(sprintf(__('Refund of split payment is not supported. Please, consider making necessary changes in %1$s Back Office.'), 'Sogecommerce'));
            }
        }
    }

    /**
     * Retrieve all refund transactions for an order keyed by transaction UUID.
     *
     * @param int|string $orderId Order entity ID
     *
     * @return array<string, array<string, mixed>> Refund transaction additional info keyed by UUID
     */
    private function getOrderRefundTransactions($orderId)
    {
        $collection = $this->collectionFactory->create();
        $collection->addOrderIdFilter($orderId);
        $collection->load();

        $refundTransactionsUuid = [];
        if (count($collection) > 0) {
            foreach ($collection as $item) {
                if ($item->getTxnType() == \Magento\Sales\Model\Order\Payment\Transaction::TYPE_REFUND) {
                    $additionalInfo = $item->getAdditionalInformation(\Magento\Sales\Model\Order\Payment\Transaction::RAW_DETAILS);
                    if ($additionalInfo && isset($additionalInfo['Transaction UUID'])) {
                        $refundTransactionsUuid[$additionalInfo['Transaction UUID']] = $additionalInfo;
                    }
                }
            }
        }

        return $refundTransactionsUuid;
    }

    /**
     * Action to do after failed refund process.
     *
     * @param int|string $errorCode Error code returned by the refund API
     * @param string     $message   Human-readable error message
     *
     * @throws WsException Always throws to signal refund failure to the caller
     *
     * @return void
     */
    public function doOnFailure($errorCode, $message)
    {
        throw new WsException($message, $errorCode);
    }

    /**
     * Translate given message.
     *
     * @param string $message Message to translate
     *
     * @return \Magento\Framework\Phrase Translated phrase
     */
    public function translate($message)
    {
        return __($message);
    }

    /**
     * Log a message at the given PSR-3 level.
     *
     * @param string $message Message to log
     * @param string $level   PSR-3 log level (default: INFO)
     *
     * @return void
     */
    public function log($message, $level = \Psr\Log\LogLevel::INFO)
    {
        $this->dataHelper->log($message, $level);
    }
}