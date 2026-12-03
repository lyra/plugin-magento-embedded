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

use Lyranetwork\SogecommerceEmbedded\Helper\Rest as RestHelper;
use Lyranetwork\SogecommerceEmbedded\Helper\Data as DataHelper;
use Lyranetwork\SogecommerceEmbedded\Helper\Payment as PaymentHelper;
use Lyranetwork\SogecommerceEmbedded\Model\Api\Form\Api as SogecommerceApi;
use Lyranetwork\SogecommerceEmbedded\Controller\Processor\ResponseProcessor;

use Lyranetwork\SogecommerceEmbedded\Model\ResponseException;
use Magento\Framework\App\Action\Action;

/**
 * Response controller for the gateway return.
 */
class Response extends Action
{
    /**
     * @var RestHelper
     */
    private $restHelper;

    /**
     * @var DataHelper
     */
    private $dataHelper;

    /**
     * @var PaymentHelper
     */
    private $paymentHelper;

    /**
     * @var \Magento\Quote\Api\CartRepositoryInterface
     */
    private $quoteRepository;

    /**
     * @var ResponseProcessor
     */
    protected $responseProcessor;

    /**
     * Constructor.
     *
     * @param RestHelper $restHelper
     * @param DataHelper $dataHelper
     * @param PaymentHelper $paymentHelper
     * @param \Magento\Quote\Api\CartRepositoryInterface $quoteRepository
     * @param \Magento\Framework\App\Action\Context $context
     * @param ResponseProcessor $responseProcessor
     */
    public function __construct(
        RestHelper $restHelper,
        DataHelper $dataHelper,
        PaymentHelper $paymentHelper,
        \Magento\Quote\Api\CartRepositoryInterface $quoteRepository,
        \Magento\Framework\App\Action\Context $context,
        ResponseProcessor $responseProcessor
    ) {
        $this->restHelper = $restHelper;
        $this->dataHelper = $dataHelper;
        $this->paymentHelper = $paymentHelper;
        $this->quoteRepository = $quoteRepository;
        $this->responseProcessor = $responseProcessor;

        parent::__construct($context);
    }

    /**
     * Main action to handle the customer return from the gateway.
     *
     * @return \Magento\Framework\Controller\Result\Redirect
     * @throws ResponseException
     */
    public function execute()
    {
        // Clear quote data.
        $this->dataHelper->getCheckout()->unsLastQuoteId()
            ->unsLastSuccessQuoteId()
            ->clearHelperData();

        try {
            $params = $this->getRequest()->getParams();
            $data = $this->prepareResponse($params);
            $answer = $this->restHelper->getProperty($data, 'answer');

            if (isset($data['fromAccount'])) {
                $transaction = isset($answer['transactions']) ? $answer['transactions'][0] : $answer;

                return $this->redirectToAccount($transaction);
            }

            $order = $this->restHelper->getProperty($data, 'order');;
            $result = $this->responseProcessor->execute($order, $answer);

            $case = $this->restHelper->getProperty($result, 'case');
            $warn = $this->restHelper->getProperty($result, 'warn');

            return $this->redirectResponse($order, $case, $warn);
        } catch (ResponseException $e) {
            $this->dataHelper->log($e->getMessage(), \Psr\Log\LogLevel::ERROR);

            return $this->redirectError();
        }
    }

    /**
     * Prepare the response data based on the response parameters.
     *
     * @param array $params
     * @return array
     * @throws ResponseException
     */
    public function prepareResponse($params) {
        if (! $this->restHelper->checkResponseFormat($params)) {
            throw new ResponseException('Invalid response received. Content: ' . json_encode($params));
        }

        $answer = json_decode($params['kr-answer'], true);
        if (! is_array($answer) || empty($answer)) {
            throw new ResponseException('Invalid response received. Content: ' . json_encode($params));
        }

        $transactions = $answer['transactions'] ?? [];
        if (! is_array($transactions) || empty ($transactions)) {
            throw new ResponseException('No transactions found in payment response. Content: ' . json_encode($params));
        }

        if (! $this->restHelper->checkResponseHash($params, $this->dataHelper->getReturnKey())) { // Check the authenticity of the request.
            throw new ResponseException(
                "{$this->dataHelper->getIpAddress()} tries to access sogecommerce_embedded/payment/response page without valid signature with parameters: " . json_encode($params)
            );
        }

        $metadata = $transactions[0]['metadata'] ?? '';
        if ($metadata && isset($metadata['fromAccount'])) {
            return [
                'answer' => $answer,
                'fromAccount' => true
            ];
        }

        $orderId = $answer['orderDetails']['orderId'] ?? null;
        if (! $orderId) {
            $this->dataHelper->log("Received empty Order ID.", \Psr\Log\LogLevel::ERROR);

            throw new ResponseException('Order ID is empty.');
        }

        $order = $this->dataHelper->getOrderByIncrementId($orderId);
        if (! $order || ! $order->getId()) {
            $this->dataHelper->log("Order not found with ID #{$orderId}.", \Psr\Log\LogLevel::ERROR);
            if (isset($metadata['quoteId']) && $quoteId = $metadata['quoteId']) {
                $this->dataHelper->log("Searching order by quote ID #{$quoteId}.");
                $order = $this->dataHelper->getOrderByQuoteId($quoteId);
            }

            if (! $quoteId || ! $order) {
                throw new ResponseException("Order not found with ID #{$orderId} and quote ID #{$quoteId}.");
            }
        }

        // Disable quote.
        $quote = $this->quoteRepository->get($order->getQuoteId());
        if ($quote->getIsActive()) {
            $quote->setIsActive(false);
            $this->quoteRepository->save($quote);

            $this->dataHelper->log("Cleared quote, order ID: #{$orderId}.");
        }

        return [
            'answer' => $answer,
            'order' => $order
        ];
    }

    /**
     * Redirect to error page (when technical error occurred).
     *
     * @param \Magento\Sales\Model\Order|null $order
     * @return \Magento\Framework\Controller\Result\Redirect
     */
    protected function redirectError(?\Magento\Sales\Model\Order $order = null): \Magento\Framework\Controller\Result\Redirect
    {
        // Clear all messages in session.
        $this->messageManager->getMessages(true);

        if ($order) {
            // For Magento versions < 2.4.0.
            $this->dataHelper->getCheckout()
                ->setLastQuoteId($order->getQuoteId())
                ->setLastOrderId($order->getId());
        }

        $checkoutStoreId = $this->dataHelper->getCheckoutStoreId();
        $storeId = $order ? $order->getStore()->getId() ?? $checkoutStoreId : $checkoutStoreId;

        $this->dataHelper->log('Redirecting to one page checkout failure page.' . ($order ? " Order #{$order->getIncrementId()}." : ''));

        return $this->createResult('checkout/onepage/failure', ['_scope' => $storeId]);
    }

    /**
     * Redirect to account page when payment means were added.
     *
     * @param array $transaction
     * @return \Magento\Framework\Controller\Result\Redirect
     */
    protected function redirectToAccount(array $transaction): \Magento\Framework\Controller\Result\Redirect
    {
        // Clear all messages in session.
        $this->messageManager->getMessages(true);

        if ($this->restHelper->getProperty($transaction, 'paymentMethodToken')) {
            $this->messageManager->addSuccessMessage(__('Payment means successfully added.'));
        } else {
            $this->messageManager->addErrorMessage(__('Unable to add payment means to your account.'));
        }

        return $this->createResult('vault/cards/listaction', ['_scope' => '1']);
    }

    /**
     * Redirect to result page (according to payment status).
     *
     * @param \Magento\Sales\Model\Order $order
     * @param int|string $case
     * @param bool $checkUrlWarn
     * @return \Magento\Framework\Controller\Result\Redirect
     */
    protected function redirectResponse(\Magento\Sales\Model\Order $order, $case, bool $checkUrlWarn = false): \Magento\Framework\Controller\Result\Redirect
    {
        /**
         * @var Magento\Checkout\Model\Session $checkout
         */
        $checkout = $this->dataHelper->getCheckout();

        // Clear all messages in session.
        $this->messageManager->getMessages(true);

        $storeId = $order->getStore()->getId();
        if ($case && $case === PaymentHelper::SUCCESS) {
            $checkout->setLastQuoteId($order->getQuoteId())
                ->setLastSuccessQuoteId($order->getQuoteId())
                ->setLastOrderId($order->getId())
                ->setLastRealOrderId($order->getIncrementId())
                ->setLastOrderStatus($order->getStatus());

            $this->dataHelper->log("Redirecting to one page checkout success page for order #{$order->getIncrementId()}.");

            $resultRedirect = $this->createResult('checkout/onepage/success', ['_scope' => $storeId]);
        } else {
            if ($case && $case === PaymentHelper::FAILURE) {
                $this->messageManager->addWarningMessage(__('Your payment was not accepted. Please, try to re-order.'));
            }

            $this->paymentHelper->restoreQuoteForOrder($order);

            $this->dataHelper->log("Redirecting to cart page for order #{$order->getIncrementId()}.");

            return $this->createResult('checkout/cart', ['_scope' => $storeId]);
        }

        return $resultRedirect;
    }

    /**
     * Create a redirect result.
     *
     * @param string $path
     * @param array $params
     * @return \Magento\Framework\Controller\Result\Redirect
     */
    private function createResult(string $path, array $params): \Magento\Framework\Controller\Result\Redirect
    {
        /**
         * @var \Magento\Framework\Controller\Result\Redirect $result
         */
        $result = $this->resultRedirectFactory->create();
        $result->setPath($path, $params);

        return $result;
    }
}