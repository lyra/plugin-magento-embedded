<?php
/**
 * Copyright © Lyra Network.
 * This file is part of Sogecommerce plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */

namespace Lyranetwork\SogecommerceEmbedded\Controller\Adminhtml\Widget;

use Lyranetwork\SogecommerceEmbedded\Helper\Data as DataHelper;
use Lyranetwork\SogecommerceEmbedded\Model\Api\Form\Api as SogecommerceApi;
use Lyranetwork\SogecommerceEmbedded\Model\Api\Rest\Api as SogecommerceRest;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\JsonFactory;

/**
 * Controller for retrieving the widget token.
 */
class Token extends Action
{
    /**
     * @var JsonFactory
     */
    protected $resultJsonFactory;

    /**
     * @var DataHelper
     */
    private $dataHelper;

    /**
     * @var \Magento\Store\Model\StoreManagerInterface
     */
    private $storeManager;

    /**
     * Token controller constructor.
     *
     * @param Context $context Backend action context
     * @param JsonFactory $resultJsonFactory JSON result factory
     * @param DataHelper $dataHelper Module helper used for configuration and logging
     * @param \Magento\Store\Model\StoreManagerInterface $storeManager Store manager
     */
    public function __construct(
        Context $context,
        JsonFactory $resultJsonFactory,
        DataHelper $dataHelper,
        \Magento\Store\Model\StoreManagerInterface $storeManager
    ) {
        parent::__construct($context);
        $this->resultJsonFactory = $resultJsonFactory;
        $this->dataHelper = $dataHelper;
        $this->storeManager = $storeManager;
    }

    /**
     * Handle the AJAX request to generate a form token for the configuration widget.
     *
     * Reads a JSON body with shop credentials, calls the Sogecommerce REST API to create
     * a payment token, and returns the result as a JSON response.
     *
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute()
    {
        // Retrieve the data sent in the body (JSON).
        $body = $this->getRequest()->getContent();
        $model = json_decode($body, true) ?: [];
        if (empty($model)) {
            $msg = 'Empty model provided for widget token generation.';
            $this->dataHelper->log($msg);

            return $this->ajaxErrorResponse($msg);
        }

        $siteId = $model['shopId'] ?? '';
        $key = $model['privateKey'] ?? '';
        $restUrl = DataHelper::getDefault('REST_URL');
        $baseCurrencyCode = $this->storeManager->getStore()->getBaseCurrencyCode();
        $currency = SogecommerceApi::findCurrencyByAlphaCode($baseCurrencyCode);
        if (! $currency) {
            $msg = "Cannot create widget form token. Unsupported Magento base currency: {$baseCurrencyCode}.";
            $this->dataHelper->log($msg);

            return $this->ajaxErrorResponse($msg);
        }

        $params = [
            "amount" => $model['wsData']['amount'],
            "currency" => $currency->getAlpha3(),
            "orderId" => "myOrderId-999999",
            "formAction" => $model['wsData']['formAction'] ?? 'PAYMENT',
            "customer" => [
                "reference" => $model['wsData']['customer']['reference'] ?? '',
                "email" => "sample@example.com"
            ],
            "contrib" => $this->dataHelper->getContrib()
        ];

        try {
            $client = new SogecommerceRest($restUrl, $siteId, $key);
            $result = $client->post('V4/Charge/CreatePayment', json_encode($params));

            if ($result['status'] != 'SUCCESS') {
                $msg = "Error while creating form token for configuration widget: " . $result['answer']['errorMessage']
                    . ' (' . $result['answer']['errorCode'] . ').';

                $detailedErrorMessage = $result['answer']['detailedErrorMessage'] ?? '';
                if (! empty($detailedErrorMessage)) {
                    $msg .= ' Detailed message: ' . $detailedErrorMessage . ' (' . $result['answer']['detailedErrorCode'] . ').';
                }

                $this->dataHelper->log($msg);

                return $this->ajaxErrorResponse($msg);
            }

            $this->dataHelper->log("Form token created successfully for configuration widget.");

            $response = $this->resultJsonFactory->create();

            return $response->setData($result);
        } catch(Exception $e) {
            $msg = 'An error occurred while creating widget form token: ' . $e->getMessage();
            $this->dataHelper->log($msg);

            return $this->ajaxErrorResponse($msg);
        }
    }

    /**
     * Returns a JSON error response with appropriate HTTP status.
     *
     * @param string|null $message Optional error message to include in the response
     *
     * @return \Magento\Framework\Controller\Result\Json
     */
    private function ajaxErrorResponse($message = null)
    {
        $result = $this->resultJsonFactory->create();
        if ($message) {
            $result->setStatusHeader(400, '1.1', 'Bad request');
        } else {
            $result->setStatusHeader(500, '1.1', 'Internal server error');
        }

        return $result->setData(
            [
                'message' => $message ?? __('An error has occurred during the token creation process.')
            ]
        );
    }
}