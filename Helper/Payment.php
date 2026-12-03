<?php
/**
 * Copyright © Lyra Network.
 * This file is part of Sogecommerce plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */

namespace Lyranetwork\SogecommerceEmbedded\Helper;

use Lyranetwork\SogecommerceEmbedded\Helper\Data as DataHelper;
use Lyranetwork\SogecommerceEmbedded\Helper\Rest as RestHelper;
use Lyranetwork\SogecommerceEmbedded\Model\Api\Form\Api as SogecommerceApi;
use Lyranetwork\SogecommerceEmbedded\Model\ResponseException;

/**
 * Payment helper holding shared keys used to store data in session/additional information.
 */
class Payment
{
    /**
     * Key to save payment token data in additional information.
     */
    const TOKEN_DATA = 'sogecommerce_token_data';

    /**
     * Key to save the payment token value.
     */
    const TOKEN = 'sogecommerce_token_data_token';

    /**
     * Key to save REST API error message for display in checkout (TEST mode only).
     */
    const REST_ERROR_MESSAGE = 'sogecommerce_rest_error';

    /**
     * Result constant indicating a successful payment.
     */
    const SUCCESS = 1;

    /**
     * Result constant indicating a failed payment.
     */
    const FAILURE = 2;

    /**
     * Result constant indicating a cancelled payment.
     */
    const CANCEL = 3;

    /**
     * Key to store the wallet type used for the payment.
     */
    const WALLET = 'sogecommerce_wallet';

    /**
     * Key to store risk-control results in additional information.
     */
    const RISK_CONTROL = 'sogecommerce_risk_control';

    /**
     * Key to store risk-assessment results in additional information.
     */
    const RISK_ASSESSMENT = 'sogecommerce_risk_assessment';

    /**
     * @var \Magento\Framework\Registry
     */
    private $registry;

    /**
     * @var \Lyranetwork\SogecommerceEmbedded\Helper\Data
     */
    private $dataHelper;

    /**
     * @var \Lyranetwork\SogecommerceEmbedded\Helper\Rest
     */
    private $restHelper;

    /**
     * @var \Magento\Sales\Model\Order\Config
     */
    private $orderConfig;

    /**
     * @var \Magento\Framework\DataObject\Factory
     */
    private $dataObjectFactory;

    /**
     * @var \Magento\Sales\Model\Order\Email\Sender\OrderSender
     */
    private $orderSender;

    /**
     * @var \Magento\Framework\Stdlib\DateTime\TimezoneInterface
     */
    private $timezone;

    /**
     * @var \Magento\Sales\Api\TransactionRepositoryInterface
     */
    private $transactionRepository;

    /**
     * @var \Magento\Sales\Model\Order\Payment\Transaction\ManagerInterface
     */
    protected $transactionManager;

    /**
     * @var \Magento\Framework\Event\ManagerInterface
     */
    protected $eventManager;

    /**
     * @var \Magento\Sales\Model\Order\CreditmemoFactory
     */
    private $creditmemoFactory;

    /**
     * @var \Magento\Sales\Model\Service\CreditmemoService
     */
    private $creditmemoService;

    /**
     * @var \Magento\SalesRule\Model\Coupon\UpdateCouponUsages
     */
    private $updateCouponUsages;

    /**
     * @var \Magento\Sales\Api\OrderManagementInterface
     */
    private $orderManagement;

    /**
     * @var \Magento\Quote\Model\QuoteRepository
     */
    private $quoteRepository;

    /**
     * @param \Magento\Framework\Registry                                       $registry
     * @param DataHelper                                                        $dataHelper
     * @param RestHelper                                                        $restHelper
     * @param \Magento\Sales\Model\Order\Config                                 $orderConfig
     * @param \Magento\Framework\DataObject\Factory                             $dataObjectFactory
     * @param \Magento\Sales\Model\Order\Email\Sender\OrderSender               $orderSender
     * @param \Magento\Framework\Stdlib\DateTime\TimezoneInterface              $timezone
     * @param \Magento\Sales\Api\TransactionRepositoryInterface                 $transactionRepository
     * @param \Magento\Sales\Model\Order\Payment\Transaction\ManagerInterface   $transactionManager
     * @param \Magento\Framework\Event\ManagerInterface                         $eventManager
     * @param \Magento\SalesRule\Model\Coupon\UpdateCouponUsages                $updateCouponUsages
     * @param \Magento\Sales\Api\OrderManagementInterface                       $orderManagement
     * @param \Magento\Quote\Model\QuoteRepository                              $quoteRepository
     * @param \Magento\Sales\Model\Order\CreditmemoFactory                      $creditmemoFactory
     * @param \Magento\Sales\Model\Service\CreditmemoService                    $creditmemoService
     */
    public function __construct(
        \Magento\Framework\Registry $registry,
        DataHelper $dataHelper,
        RestHelper $restHelper,
        \Magento\Sales\Model\Order\Config $orderConfig,
        \Magento\Framework\DataObject\Factory $dataObjectFactory,
        \Magento\Sales\Model\Order\Email\Sender\OrderSender $orderSender,
        \Magento\Framework\Stdlib\DateTime\TimezoneInterface $timezone,
        \Magento\Sales\Api\TransactionRepositoryInterface $transactionRepository,
        \Magento\Sales\Model\Order\Payment\Transaction\ManagerInterface $transactionManager,
        \Magento\Framework\Event\ManagerInterface $eventManager,
        \Magento\SalesRule\Model\Coupon\UpdateCouponUsages $updateCouponUsages,
        \Magento\Sales\Api\OrderManagementInterface $orderManagement,
        \Magento\Quote\Model\QuoteRepository $quoteRepository,
        \Magento\Sales\Model\Order\CreditmemoFactory $creditmemoFactory,
        \Magento\Sales\Model\Service\CreditmemoService $creditmemoService
    ) {
        $this->registry = $registry;
        $this->dataHelper = $dataHelper;
        $this->restHelper = $restHelper;
        $this->orderConfig = $orderConfig;
        $this->dataObjectFactory = $dataObjectFactory;
        $this->orderSender = $orderSender;
        $this->timezone = $timezone;
        $this->transactionRepository = $transactionRepository;
        $this->transactionManager = $transactionManager;
        $this->eventManager = $eventManager;
        $this->updateCouponUsages = $updateCouponUsages;
        $this->orderManagement = $orderManagement;
        $this->quoteRepository = $quoteRepository;
        $this->creditmemoFactory = $creditmemoFactory;
        $this->creditmemoService = $creditmemoService;
    }

    /**
     * Confirm and save a successful payment for the given order.
     *
     * Updates authorised amounts, determines the new order state/status,
     * saves gateway response data, optionally creates an invoice, and
     * sends the order confirmation e-mail.
     *
     * @param \Magento\Sales\Model\Order $order  The order to register the payment on
     * @param array<string, mixed>       $answer Decoded payment gateway REST answer
     *
     * @return void
     */
    public function registerOrder(\Magento\Sales\Model\Order $order, array $answer)
    {
        $this->dataHelper->log("Saving payment for order #{$order->getIncrementId()}.");

        $this->registry->unregister('current_order');
        $this->registry->register('current_order', $order);

        $transaction = RestHelper::getTransaction($answer);

        // Update authorised amount.
        $order->getPayment()->setAmountAuthorized($order->getTotalDue());
        $order->getPayment()->setBaseAmountAuthorized($order->getBaseTotalDue());

        // Retrieve new order state and status.
        $stateObject = $this->nextOrderState($order, $transaction);
        $state = $stateObject->getState();
        $status = $stateObject->getStatus();

        $this->dataHelper->log("Order #{$order->getIncrementId()}, new state: {$state}," . " new status: {$status}.");

        $order->setState($state)
            ->setStatus($status)
            ->addStatusHistoryComment($this->restHelper->getErrorMessage($transaction));

        // Save gateway responses.
        $this->updatePaymentInfo($order, $answer, true);

        // Try to create invoice.
        $this->createInvoice($order);

        $this->dataHelper->log("Payment information for order #{$order->getIncrementId()} as been updated.");

        $order->save();

        $this->dataHelper->log("Saving payment for order #{$order->getIncrementId()} has been successful.");

        $this->updateTotalPaidAmount($order, $answer, true);

        if ($order->getSendEmail() === null /* not set */ || $order->getSendEmail() /* set to true */) {
            $this->dataHelper->log("Sending e-mail for order #{$order->getIncrementId()}.");

            $this->orderSender->send($order);

            $this->dataHelper->log("E-mail for order #{$order->getIncrementId()} has been sent.");
        }
    }

    /**
     * Determine the new Magento order state and status from the gateway transaction data.
     *
     * @param \Magento\Sales\Model\Order $order       The order being processed
     * @param array<string, mixed>       $transaction Normalised transaction data (from RestHelper::getTransaction())
     *
     * @return \Magento\Framework\DataObject State object with `state` and `status` properties
     */
    public function nextOrderState(\Magento\Sales\Model\Order $order, array $transaction): \Magento\Framework\DataObject
    {
        $transactionStatus = $transaction["status"] ?? "";
        if (SogecommerceApi::isToValidatePayment($transactionStatus)) {
            $newStatus = 'sogecommerce_embedded_to_validate';
            $newState = \Magento\Sales\Model\Order::STATE_PAYMENT_REVIEW;
        } elseif (SogecommerceApi::isPendingPayment($transactionStatus)) {
            $newStatus = 'payment_review';
            $newState = \Magento\Sales\Model\Order::STATE_PAYMENT_REVIEW;
        } else {
            $newStatus = \Magento\Sales\Model\Order::STATE_PROCESSING;

            $processingStatuses = $this->orderConfig->getStateStatuses(
                \Magento\Sales\Model\Order::STATE_PROCESSING,
                false
            );
            $newState = in_array($newStatus, $processingStatuses) ? \Magento\Sales\Model\Order::STATE_PROCESSING :
                \Magento\Sales\Model\Order::STATE_NEW;
        }

        $stateObject = $this->dataObjectFactory->create();
        $stateObject->setState($newState);
        $stateObject->setStatus($newStatus);

        return $stateObject;
    }

    /**
     * Update the Magento order payment object with data from the gateway REST answer.
     *
     * Stores card details, 3DS authentication results, risk-control/assessment data,
     * and creates or updates payment transactions accordingly.
     *
     * @param \Magento\Sales\Model\Order $order         The order whose payment information should be updated
     * @param array<string, mixed>       $answer        Decoded payment gateway REST answer
     * @param bool                       $registerOrder Whether the call is part of an initial order registration
     *
     * @return void
     */
    public function updatePaymentInfo(\Magento\Sales\Model\Order $order, array $answer, bool $registerOrder = false)
    {
        $this->dataHelper->log("Updating payment information for order #{$order->getIncrementId()}.");

        $paymentResult = RestHelper::getPaymentResult($answer);

        $amount = $paymentResult['amount'];
        if (empty($amount)) {
            $this->dataHelper->log("No transaction information to update payment for order #{$order->getIncrementId()}.");

            return;
        }

        // Set common payment information.
        $order->getPayment()
            ->setCcTransId($paymentResult['uuid'])
            ->setCcType($this->restHelper->getProperty($paymentResult, 'cardBrand'))
            ->setCcStatus($paymentResult['errorCode'])
            ->setCcStatusDescription($this->restHelper->getErrorMessage($paymentResult));

        $restErrorMsg = $this->restHelper->getErrorMessage($paymentResult);
        if ($restErrorMsg) {
            $order->getPayment()->setAdditionalInformation(self::REST_ERROR_MESSAGE, $restErrorMsg);
        } else {
            $order->getPayment()->unsAdditionalInformation(self::REST_ERROR_MESSAGE);
        }

        $currencyCode = SogecommerceApi::getCurrencyNumCode($paymentResult['currency']);
        $currency = SogecommerceApi::findCurrencyByNumCode($currencyCode);

        $orderDetails = $this->restHelper->getProperty($answer, 'orderDetails');
        if ($authorizedAmount = $this->restHelper->getProperty($orderDetails, 'orderTotalAmount')) {
            $order->getPayment()->setAdditionalInformation('authorized_amount', $currency->convertAmountToFloat($authorizedAmount) . ' ' . $currency->getAlpha3());
        }

        // Store installments number.
        $installmentNumber = $this->restHelper->getProperty($paymentResult, 'installmentNumber');
        if (is_numeric($installmentNumber)) {
            $order->getPayment()->setAdditionalInformation('payment_option_code', $installmentNumber);
        }

        // 3DS authentication result.
        $threedsCavv = $this->restHelper->getProperty($paymentResult, 'cavv');
        $threedsStatus = $this->getThreedsStatus($this->restHelper->getProperty($paymentResult, 'authenticationStatus'));
        $threedsAuthType = $this->restHelper->getProperty($paymentResult, 'authenticationType');

        // Save payment infos to sales_flat_order_payment.
        $order->getPayment()
            ->setCcSecureVerify($threedsCavv)
            ->setAdditionalInformation('threeds_status', $threedsStatus)
            ->setAdditionalInformation('threeds_auth_type', $threedsAuthType);

        if (RestHelper::isCancelledPayment($paymentResult)) {
            // No more data to save.
            return;
        }

        $wallet = $this->restHelper->getProperty($paymentResult, 'wallet');
        if (! empty($wallet)) {
            $order->getPayment()->setAdditionalInformation(self::WALLET, $wallet);
        }

        // Save risk control result if any.
        $riskControl = $this->restHelper->getRiskControl($paymentResult);
        if (! empty($riskControl)) {
            $order->getPayment()->setAdditionalInformation(self::RISK_CONTROL, serialize($riskControl));
        }

        // Save risk assessment result if any.
        $riskAssessment = $this->restHelper->getRiskAssessment($paymentResult);
        if (! empty($riskAssessment)) {
            $order->getPayment()->setAdditionalInformation(self::RISK_ASSESSMENT, serialize($riskAssessment));
        }

        if ($paymentResult['cardBrand'] === 'MULTI') {
            $sequences = json_decode($paymentResult['paymentSequence'], true);
            $transactions = $sequences['transactions'] ?? [];

            $wallet = [];

            // Save transaction details to sales_payment_transaction.
            foreach ($transactions as $transaction) {
                $expiry = '';
                $expiryMonth = $this->restHelper->getProperty($transaction, 'expiryMonth');
                $expiryYear = $this->restHelper->getProperty($transaction, 'expiryYear');
                if (! empty($expiryMonth) && ! empty($expiryYear)) {
                    $expiry = str_pad($expiryMonth, 2, '0', STR_PAD_LEFT) . ' / ' . $expiryYear;
                }

                $sequenceNumber = $this->restHelper->getProperty($transaction, 'sequenceNumber');
                $transactionUuid = $this->restHelper->getProperty($transaction, 'uuid');

                // Save paid amount.
                $amount = round($currency->convertAmountToFloat($this->restHelper->getProperty($transaction, 'amount')), $currency->getDecimals());

                $amountDetail = $amount . ' ' . $currency->getAlpha3();

                $wallet = $this->restHelper->getProperty($transaction, 'wallet');
                $brand = $wallet ?? $this->restHelper->getProperty($transaction, 'cardBrand');
                $tranStatus = $this->restHelper->getProperty($transaction, 'status');

                $additionalInfo = [
                    'Transaction Type' => $this->restHelper->getProperty($transaction, 'operationType'),
                    'Amount' => $amountDetail,
                    'Transaction ID' => $this->restHelper->getProperty($transaction, 'transId') . '-' . $sequenceNumber,
                    'Transaction UUID' => $this->restHelper->getProperty($transaction, 'uuid'),
                    'Transaction Status' => $tranStatus,
                    'Means of payment' => $brand,
                    'Card Number' =>$this->restHelper->getProperty($transaction, 'cardNumber'),
                    'Expiration Date' => $expiry
                ];

                $transactionType = $this->convertTransactionType($tranStatus);

                $this->addTransaction($order->getPayment(), $transactionType, $transactionUuid, $additionalInfo);

                if (! empty($wallet)) {
                    $wallet[$sequenceNumber] = $wallet;
                }
            }

            $order->getPayment()->setAdditionalInformation(self::WALLET, $wallet);
        } else {
            $expiryMonth = $paymentResult['expiryMonth'];
            $expiryYear = $paymentResult['expiryYear'];

            // Save payment infos to sales_flat_order_payment.
            $order->getPayment()
                ->setCcExpMonth($expiryMonth)
                ->setCcExpYear($expiryYear)
                ->setCcNumberEnc($paymentResult['cardNumber']);

            // Save transaction details to sales_payment_transaction.
            $expiry = '';
            if ($expiryMonth && $expiryYear) {
                $expiry = str_pad($expiryMonth, 2, '0', STR_PAD_LEFT) . ' / ' . $expiryYear;
            }

            // Magento transaction type.
            $transactionType = $this->convertTransactionType($paymentResult['status']);

            // Total payment amount.
            $totalAmount = (int) $amount;

            $effectiveCurrencyCode = $paymentResult['effectiveCurrency'];
            $effectiveAmount = $paymentResult['effectiveAmount'];
            if ($effectiveCurrencyCode && ($effectiveCurrencyCode === $paymentResult['currency'])) {
                $totalAmount = $effectiveAmount; // Use effective_amount to get recurrence amount.
            }

            $floatAmount = round($currency->convertAmountToFloat($totalAmount), $currency->getDecimals());
            $amountDetail = $floatAmount . ' ' . $currency->getAlpha3();

            if ($effectiveAmount && ($paymentResult['currency'] !== $effectiveAmount)) {
                // Effective amount.
                $effectiveCurrency = SogecommerceApi::findCurrencyByNumCode(SogecommerceApi::getCurrencyNumCode($effectiveCurrencyCode));

                $effectiveAmount = round(
                    $effectiveCurrency->convertAmountToFloat($effectiveAmount),
                    $effectiveCurrency->getDecimals()
                );

                $amountDetail = $effectiveAmount . ' ' . $effectiveCurrency->getAlpha3() . ' (' . $amountDetail . ')';
            }

            $timestamp = strtotime($this->restHelper->getProperty($paymentResult, 'expectedCaptureDate') . ' UTC');
            $date = new \DateTime();
            $date->setTimestamp($timestamp);
            $presentationDate = $this->timezone->formatDateTime(
                $date,
                \IntlDateFormatter::SHORT,
                \IntlDateFormatter::SHORT,
                null,
                null,
                ('MM/dd/yyyy')
            );

            $additionalInfo = [
                'Transaction Type' => $paymentResult['operationType'],
                'Amount' => $amountDetail,
                'Presentation Date' => $presentationDate,
                'Transaction ID' => $paymentResult['transId'] . '-' . $paymentResult['sequenceNumber'],
                'Transaction UUID' => $paymentResult['uuid'],
                'Transaction Status' => $paymentResult['status'],
                'Means of payment' => $paymentResult['wallet'] ?? $paymentResult['cardBrand'],
                'Card Number' => $paymentResult['cardNumber'],
                'Expiration Date' => $expiry,
                '3DS Authentication' => $threedsStatus,
                '3DS Certificate' => $threedsCavv,
                'Authentication Type' => $threedsAuthType
            ];

            $this->addTransaction($order->getPayment(), $transactionType, $paymentResult['uuid'], $additionalInfo);
        }

        // Skip automatic transaction creation.
        $order->getPayment()
            ->setTransactionId(null)
            ->setSkipTransactionCreation(true);

        $this->dataHelper->log("Payment information updated for order #{$order->getIncrementId()}.");
    }

    /**
     * Cancel the given order following a failed or refused payment.
     *
     * Registers the cancellation reason from the gateway answer, updates payment
     * information, persists the order, dispatches the cancel event, and adjusts
     * coupon usage counters.
     *
     * @param \Magento\Sales\Model\Order $order  The order to cancel
     * @param array<string, mixed>       $answer Decoded payment gateway REST answer
     *
     * @return void
     */
    public function cancelOrder(\Magento\Sales\Model\Order $order, array $answer)
    {
        $this->dataHelper->log("Canceling order #{$order->getIncrementId()}.");

        $transaction = RestHelper::getTransaction($answer);

        $order->registerCancellation($this->restHelper->getErrorMessage($transaction));

        $this->updatePaymentInfo($order, $answer);

        $this->dataHelper->log("Saving cancelled order #{$order->getIncrementId()}.");

        $order->save();

        $this->dataHelper->log("Order #{$order->getIncrementId()} has been cancelled.");

        $this->eventManager->dispatch('order_cancel_after', [
            'order' => $order
        ]);

        try {
            $this->updateCouponUsages->execute($order, false);
        } catch (ResponseException $e) {
            $this->dataHelper->log("Error occurred while updating coupon usage for order #{$order->getIncrementId()}: {$e->getMessage()}.");
        }
    }

    /**
     * Reverse a previous cancellation and re-register the order as paid.
     *
     * Re-places the order, resets all cancelled totals and item quantities,
     * then calls {@see registerOrder()} to save the confirmed payment and
     * dispatches the post-checkout event.
     *
     * @param \Magento\Sales\Model\Order $order  The previously cancelled order to restore
     * @param array<string, mixed>       $answer Decoded payment gateway REST answer
     *
     * @return void
     */
    public function unCancelOrder(\Magento\Sales\Model\Order $order, array $answer)
    {
        $order = $this->orderManagement->place($order);

        // Un-cancel order items.
        foreach ($order->getAllItems() as $item) {
            $item->setTaxCanceled(0);
            $item->setDiscountTaxCompensationCanceled(0);
            $item->setData("qty_canceled", 0)->save();
        }

        // Reset order attribute set when canceled.
        $order->setSubtotalCanceled(0);
        $order->setBaseSubtotalCanceled(0);
        $order->setTaxCanceled(0);
        $order->setBaseTaxCanceled(0);
        $order->setShippingCanceled(0);
        $order->setBaseShippingCanceled(0);
        $order->setDiscountCanceled(0);
        $order->setBaseDiscountCanceled(0);
        $order->setTotalCanceled(0);
        $order->setBaseTotalCanceled(0);

        // Save order and optionally create invoice.
        $this->registerOrder($order, $answer);

        $this->eventManager->dispatch(
            'checkout_submit_all_after',
            [
                'order' => $order,
                'quote' => $this->quoteRepository->get($order->getQuoteId())
            ]
        );
    }

    /**
     * Create an offline-capture invoice for the given order if applicable.
     *
     * Skips invoice creation when the order status is not 'processing', when
     * the order cannot be invoiced, or when an invoice for the current
     * transaction ID already exists.
     *
     * @param \Magento\Sales\Model\Order $order The order for which to create an invoice
     *
     * @return void
     */
    public function createInvoice(\Magento\Sales\Model\Order $order)
    {
        if (($order->getStatus() !== 'processing') || ! $order->canInvoice()) {
            $this->dataHelper->log("Creating invoice not allowed for order #{$order->getIncrementId()}.");

            return;
        }

        // Check if an invoice already exists for this order.
        if ($order->hasInvoices()) {
            $alreadyInvoiced = false;
            $transId = $order->getPayment()->getLastTransId();

            $invoices = $order->getInvoiceCollection();
            foreach ($invoices as $invoice) {
                if ($invoice->getTransactionId() === $transId) {
                    $alreadyInvoiced = true;

                    break;
                }
            }

            if ($alreadyInvoiced) {
                $this->dataHelper->log("Invoice already exists for order #{$order->getIncrementId()} with transaction ID #{$transId}.");

                return;
            }
        }

        $this->dataHelper->log("Creating invoice for order #{$order->getIncrementId()}.");

        // Convert order to invoice.
        $invoice = $order->prepareInvoice();
        $invoice->setRequestedCaptureCase(\Magento\Sales\Model\Order\Invoice::CAPTURE_OFFLINE);
        $invoice->setTransactionId($order->getPayment()->getLastTransId());
        $invoice->register()->save();
        $order->addRelatedObject($invoice);

        // Add history entry.
        $order->addStatusHistoryComment(__('Invoice %1 was created.', $invoice->getIncrementId()));

        $this->dataHelper->log("Invoice created for order #{$order->getIncrementId()}.");
    }

    /**
     * Recalculate and persist the total paid amount for multi-payment orders.
     *
     * For newly registered orders the effective amount from the gateway answer is
     * used directly. For already-saved orders the paid amount is summed up from
     * the existing non-pending transactions.
     *
     * @param \Magento\Sales\Model\Order $order         The order to update
     * @param array<string, mixed>       $answer        Decoded payment gateway REST answer
     * @param bool                       $registerOrder Whether this is called during initial order registration
     *
     * @return void
     */
    public function updateTotalPaidAmount(\Magento\Sales\Model\Order $order, array $answer, $registerOrder = false)
    {
        $paymentResult = RestHelper::getPaymentResult($answer);
        if ($paymentResult['cardBrand'] !== 'MULTI') {
            return;
        }

        $tranStatus = $paymentResult['status'];
        if ($registerOrder && ! SogecommerceApi::isToValidatePayment($tranStatus)) {
            $currencyCode = SogecommerceApi::getCurrencyNumCode($paymentResult['currency']);
            $currency = SogecommerceApi::findCurrencyByNumCode($currencyCode);
            $effectiveAmount = $paymentResult['effectiveAmount'];
            $totalPaid = round($currency->convertAmountToFloat($effectiveAmount), $currency->getDecimals());
        } else {
            $orderTransactions = $this->dataHelper->getTransactionsList($this->convertTransactionType($tranStatus), $order->getId());
            if (! is_array($orderTransactions) || count($orderTransactions) == 0) {
                return;
            }

            $totalPaid = 0;
            foreach ($orderTransactions as $transaction) {
                $additionalInfo = $transaction->getAdditionalInformation(\Magento\Sales\Model\Order\Payment\Transaction::RAW_DETAILS);
                $status = $additionalInfo['Transaction Status'];
                if (! $status || SogecommerceApi::isPendingPayment($status)) {
                    continue;
                }

                $amountDetail = explode(" ", $additionalInfo['Amount'])[0];
                $totalPaid += (float) $amountDetail;
            }
        }

        $order->setTotalPaid($totalPaid);
        $order->save();
    }

    /**
     * Convert gateway transaction status to magento transaction type.
     *
     * @param string $transStatus
     *
     * @return string
     */
    public function convertTransactionType(string $transStatus): string
    {
        if (SogecommerceApi::isPendingPayment($transStatus)) {
            return \Magento\Sales\Model\Order\Payment\Transaction::TYPE_AUTH;
        }

        if (SogecommerceApi::isAcceptedPayment($transStatus)) {
            return \Magento\Sales\Model\Order\Payment\Transaction::TYPE_CAPTURE;
        }

        return \Magento\Sales\Model\Order\Payment\Transaction::TYPE_VOID;
    }

    /**
     * Handles parent-transaction linking and closing, then delegates to
     * {@see \Magento\Sales\Model\Order\Payment::addTransaction()}.
     *
     * @param \Magento\Sales\Model\Order\Payment $payment        The order payment object
     * @param string                             $type           Transaction type constant (TYPE_AUTH, TYPE_CAPTURE, TYPE_VOID)
     * @param string                             $transactionId  Gateway transaction identifier
     * @param array<string, mixed>               $additionalInfo Additional info stored as RAW_DETAILS
     *
     * @return \Magento\Sales\Model\Order\Payment\Transaction|null
     */
    public function addTransaction(\Magento\Sales\Model\Order\Payment $payment, string $type, string $transactionId, array $additionalInfo): ?\Magento\Sales\Model\Order\Payment\Transaction
    {
        if ($type !== \Magento\Sales\Model\Order\Payment\Transaction::TYPE_AUTH) {
            $parentTransaction = $this->transactionRepository->getByTransactionId(
                $transactionId,
                $payment->getId(),
                $payment->getOrder()->getId()
            );

            if ($parentTransaction && $parentTransaction->getId() && ($parentTransaction->getTxnType() !== $type)) {
                $transactionId = $this->transactionManager->generateTransactionId($payment, $type, $parentTransaction);
                $payment->setShouldCloseParentTransaction(true);
            }
        } else {
            $payment->setIsTransactionClosed(0);
        }

        $payment->setTransactionId($transactionId);

        $payment->setTransactionAdditionalInfo(
            \Magento\Sales\Model\Order\Payment\Transaction::RAW_DETAILS,
            $additionalInfo
        );

        $transactionExists = $this->transactionManager->isTransactionExists(
            $payment->getTransactionId(),
            $payment->getId(),
            $payment->getOrder()->getId()
        );

        $payment->setSkipTransactionCreation(false);
        $transaction = $payment->addTransaction($type, null, true);

        $msg = $transactionExists ? 'Transaction %1 was updated.' : 'Transaction %1 was created.';
        $payment->getOrder()->addStatusHistoryComment(__($msg, $payment->getTransactionId()));

        return $transaction;
    }

    /**
     * Restore the shopping cart (quote) associated with a failed/cancelled order.
     *
     * Re-activates the quote, clears the reserved order ID, and replaces the
     * current checkout quote so the customer can quickly re-order.
     *
     * @param \Magento\Sales\Model\Order $order The order whose quote should be restored
     *
     * @return void
     */
    public function restoreQuoteForOrder($order)
    {
        $checkout = $this->dataHelper->getCheckout();
        $quote = $this->quoteRepository->get($order->getQuoteId());
        if ($quote && $quote->getId()) {
            $this->dataHelper->log("Restore cart for order #{$order->getIncrementId()} to allow re-order quicker.");

            $quote->setIsActive(true)->setReservedOrderId(null);
            $this->quoteRepository->save($quote);

            // To comply with Magento\Checkout\Model\Session::restoreQuote() method.
            $checkout->replaceQuote($quote)->unsLastRealOrderId();
            $this->eventManager->dispatch('restore_quote', ['order' => $order, 'quote' => $quote]);
        }
    }

    /**
     * Create a refund transaction entry for the given payment.
     *
     * When $createCreditMemo is true and the refund covers the full order amount,
     * a Magento credit memo is also created automatically.
     *
     * @param \Magento\Sales\Model\Order\Payment $payment          The order payment object
     * @param array<string, mixed>               $refundResult     Normalised refund transaction data
     * @param bool                               $createCreditMemo Whether to attempt automatic credit-memo creation
     *
     * @return void
     */
    public function createRefundTransaction($payment, $refundResult, $createCreditMemo = false)
    {
        // Save paid amount.
        $currencyCode = SogecommerceApi::getCurrencyNumCode($refundResult['currency']);
        $currency = SogecommerceApi::findCurrencyByNumCode($currencyCode);
        $amount = round(
            $currency->convertAmountToFloat($refundResult['amount']),
            $currency->getDecimals()
        );

        // Try to create credit memo for refund from Sogecommerce BO.
        if ($createCreditMemo) {
            $order = $payment->getOrder();

            // Check if display currency is used for refund, otherwise use amount in base currency.
            if ($order->getOrderCurrencyCode() !== $currency->getAlpha3()) {
                $totalOrderAmount = $order->getBaseGrandTotal();
            } else {
                $totalOrderAmount = $order->getGrandTotal();
            }

            $orderAmount = round(
                $totalOrderAmount,
                $currency->getDecimals()
            );

            if ($amount === $orderAmount) {
                // Total refund: we can create a credit memo in Magento.
                try {
                    $creditMemo = $this->creditmemoFactory->createByOrder($order);
                    $this->creditmemoService->refund($creditMemo, true);

                    $this->dataHelper->log("Credit memo successfully created for order #{$order->getIncrementId()}.");
                } catch (ResponseException $e) {
                    $this->dataHelper->log(
                        "Error while creating credit memo for order #{$order->getIncrementId()}: {$e->getMessage()}.",
                        \Psr\Log\LogLevel::ERROR
                    );
                }
            }
        }

        $expiry = '';
        $expiryMonth = $refundResult['expiryMonth'];
        $expiryYear = $refundResult['expiryYear'];
        if ($expiryMonth && $expiryYear) {
            $expiry = str_pad($expiryMonth, 2, '0', STR_PAD_LEFT) . ' / ' .
                $expiryYear;
        }

        $sequenceNumber = $refundResult['sequenceNumber'];
        $transactionId = $refundResult['transId'] . '-' . $sequenceNumber;
        $amountDetail = $amount . ' ' . $currency->getAlpha3();

        $effectiveCurrencyCode = $refundResult['effectiveCurrency'];
        $effectiveAmount = $refundResult['effectiveAmount'];
        if ($effectiveCurrencyCode && ($refundResult['currency'] !== $effectiveCurrencyCode)) {
            $effectiveCurrency = SogecommerceApi::findCurrencyByNumCode(SogecommerceApi::getCurrencyNumCode($effectiveCurrencyCode));

            $effectiveAmount = round(
                $effectiveCurrency->convertAmountToFloat($effectiveAmount),
                $effectiveCurrency->getDecimals()
            );

            $amountDetail = $effectiveAmount . ' ' . $effectiveCurrency->getAlpha3() . ' (' . $amountDetail . ')';
        }

        $additionalInfo = [
            'Transaction Type' => 'CREDIT',
            'Amount' => $amountDetail,
            'Transaction ID' => $transactionId,
            'Transaction UUID' => $refundResult['uuid'],
            'Transaction Status' => $refundResult['status'],
            'Means of payment' => $refundResult['wallet'] ?? $refundResult['cardBrand'],
            'Card Number' => $refundResult['cardNumber'],
            'Expiration Date' => $expiry,
            '3DS Certificate' => ''
        ];

        $transactionType = \Magento\Sales\Model\Order\Payment\Transaction::TYPE_REFUND;

        $this->addTransaction(
            $payment,
            $transactionType,
            $transactionId,
            $additionalInfo
        );

        $this->addTransaction($payment, $transactionType, $transactionId, $additionalInfo);
    }

    /**
     * Convert a raw 3DS authentication status code to a human-readable label.
     *
     * @param string $status Raw 3DS status code ('Y', 'N', 'U', 'A', or other)
     *
     * @return string Human-readable status label, or the original code if unknown
     */
    private function getThreedsStatus(string $status): string
    {
        switch ($status) {
            case 'Y':
                return 'SUCCESS';

            case 'N':
                return 'FAILED';

            case 'U':
                return 'UNAVAILABLE';

            case 'A':
                return 'ATTEMPT';

            default :
                return $status;
        }
    }
}