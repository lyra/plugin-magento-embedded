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
use Lyranetwork\SogecommerceEmbedded\Model\Api\Form\Api as SogecommerceApi;
use Lyranetwork\SogecommerceEmbedded\Controller\Processor\NotifyProcessor;
use Lyranetwork\SogecommerceEmbedded\Model\ResponseException;

use Magento\Framework\App\Action\Action;

/**
 * Notify IPN controller.
 */
class Notify extends Action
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
     * @var \Magento\Quote\Api\CartRepositoryInterface
     */
    private $quoteRepository;

    /**
     * @var NotifyProcessor
     */
    private $notifyProcessor;

    /**
     * @var \Magento\Checkout\Model\Type\Onepage
     */
    protected $onepage;

    /**
     * @var \Magento\Store\Model\StoreManagerInterface
     */
    protected $storeManager;

    /**
     * @var \Magento\Framework\Controller\Result\JsonFactory
     */
    protected $resultJsonFactory;

    /**
     * Constructor.
     *
     * @param \Magento\Framework\App\Action\Context $context
     * @param RestHelper $restHelper
     * @param DataHelper $dataHelper
     * @param \Magento\Quote\Api\CartRepositoryInterface $quoteRepository
     * @param \Magento\Checkout\Model\Type\Onepage $onepage
     * @param \Magento\Store\Model\StoreManagerInterface $storeManager
     * @param \Magento\Framework\Controller\Result\JsonFactory $resultJsonFactory
     * @param NotifyProcessor $notifyProcessor
     */
    public function __construct(
        \Magento\Framework\App\Action\Context $context,
        RestHelper $restHelper,
        DataHelper $dataHelper,
        \Magento\Quote\Api\CartRepositoryInterface $quoteRepository,
        \Magento\Checkout\Model\Type\Onepage $onepage,
        \Magento\Store\Model\StoreManagerInterface $storeManager,
        \Magento\Framework\Controller\Result\JsonFactory $resultJsonFactory,
        NotifyProcessor $notifyProcessor
    )
    {
        $this->restHelper = $restHelper;
        $this->dataHelper = $dataHelper;
        $this->quoteRepository = $quoteRepository;
        $this->onepage = $onepage;
        $this->storeManager = $storeManager;
        $this->resultJsonFactory = $resultJsonFactory;
        $this->notifyProcessor = $notifyProcessor;

        parent::__construct($context);
    }

    /**
     * Main action to handle the IPN notification.
     *
     * @return \Magento\Framework\Controller\Result\Json|void
     */
    public function execute()
    {
        if (! $this->getRequest()->isPost()) {
            return;
        }

        try {
            $params = $this->getRequest()->getParams();
            $data = $this->prepareResponse($params);

            $order = $data['order'];
            $answer = $data['answer'];

            $case = $this->notifyProcessor->execute($order, $answer);

            return $this->renderResponse(SogecommerceApi::getOutputForGateway($case));
        } catch (ResponseException $e) {
            return $this->renderResponse($e->getMessage());
        }
    }

    /**
     * Prepare the response data based on the IPN parameters.
     *
     * @param array $params
     * @return array
     * @throws ResponseException
     */
    protected function prepareResponse(array $params): array
    {
        // Check the validity of the request.
        if (! $this->restHelper->checkResponseFormat($params)) {
            $this->dataHelper->log('Invalid response received. Content: ' . json_encode($params), \Psr\Log\LogLevel::ERROR);

            throw new ResponseException('KO-Invalid IPN request received.');
        }

        $answer = json_decode($params['kr-answer'], true);
        if (! is_array($answer) || empty($answer)) {
            $this->dataHelper->log('Invalid response received. Content: ' . json_encode($params), \Psr\Log\LogLevel::ERROR);

            throw new ResponseException('KO-Invalid IPN request received.');
        }

        $orderCycle = $answer['orderCycle'] ?? '';

        // Ignore IPN response with abandoned/expired status if order cycle is not closed.
        if (RestHelper::isAbandonedPayment($answer['orderStatus']) && ($orderCycle !== 'CLOSED')) {
            $this->dataHelper->log("Abandoned or Expired payment but order cycle is not closed, IPN will be ignored.");

            throw new ResponseException('KO-Payment abandoned or expired.');
        }

        $transactions = $answer['transactions'] ?? [];
        if (! is_array($transactions) || empty ($transactions)) {
            $this->dataHelper->log('No transactions found in payment response. Content: ' . json_encode($params), \Psr\Log\LogLevel::ERROR);

            throw new ResponseException('No transactions found in payment response. Content: ' . json_encode($params));
        }

        $orderId = $answer['orderDetails']['orderId'] ?? null;
        if (! $orderId) {
            $this->dataHelper->log("Received empty order ID.", \Psr\Log\LogLevel::ERROR);

            throw new ResponseException('Order ID is empty.');
        }

        $order = $this->dataHelper->getOrderByIncrementId($orderId);
        if (! $order || ! $order->getId()) {
            $this->dataHelper->log("Order not found with ID #{$orderId}.", \Psr\Log\LogLevel::ERROR);

            throw new ResponseException('Order not found.');
        }

        // Disable quote.
        $quote = $this->quoteRepository->get($order->getQuoteId());
        if ($quote->getIsActive()) {
            $quote->setIsActive(false);
            $this->quoteRepository->save($quote);
            $this->dataHelper->log("Cleared quote, order ID: #{$orderId}.");
        }

        // Get store id from order.
        $storeId = $order->getStore()->getId();

        // Init app with correct store ID.
        $this->storeManager->setCurrentStore($storeId);

        // Check the authenticity of the request.
        if (! $this->restHelper->checkResponseHash($params, $this->dataHelper->getPrivateKey($storeId))) {
            // Authentication failed.
            $this->dataHelper->log(
                "{$this->dataHelper->getIpAddress()} tries to access sogecommerce_embedded/payment/notify page without valid signature with parameters: " . json_encode($params),
                \Psr\Log\LogLevel::ERROR
            );

            throw new ResponseException(SogecommerceApi::getOutputForGateway('auth_fail'));
        }

        return [
            'answer' => $answer,
            'order' => $order
        ];
    }

    /**
     * Render the JSON response for the gateway.
     *
     * @param string $message
     * @return \Magento\Framework\Controller\Result\Json
     */
    protected function renderResponse(string $message): \Magento\Framework\Controller\Result\Json
    {
        $result = $this->resultJsonFactory->create();
        if ($message === "order_not_found") {
            $result->setStatusHeader(500, '1.1', 'Internal server error');
            $message = SogecommerceApi::getOutputForGateway($message);
        } else {
            $result->setStatusHeader(200);
        }

        return $result->setData($message);
    }
}