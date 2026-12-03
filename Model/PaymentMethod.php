<?php
/**
 * Copyright © Lyra Network.
 * This file is part of Sogecommerce plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */

namespace Lyranetwork\SogecommerceEmbedded\Model;

use Lyranetwork\SogecommerceEmbedded\Helper\Data as DataHelper;
use Lyranetwork\SogecommerceEmbedded\Helper\Payment as PaymentHelper;
use Lyranetwork\SogecommerceEmbedded\Model\Api\Rest\Api as SogecommerceRestApi;
use Lyranetwork\SogecommerceEmbedded\Model\Api\Form\Api as SogecommerceApi;
use Lyranetwork\SogecommerceEmbedded\Model\Api\Refund\Api as SogecommerceRefund;
use Lyranetwork\SogecommerceEmbedded\Model\Api\Refund\orderInfo as SogecommerceOrderInfo;

/**
 * Sogecommerce embedded payment method.
 *
 * Declares capabilities used by Magento checkout and payments workflow.
 */
class PaymentMethod extends \Magento\Payment\Model\Method\AbstractMethod
{
    const CART_MAX_NB_PRODUCTS = 85;

    protected $_isInitializeNeeded = true;

    /**
     * Payment method code as declared in etc configuration.
     *
     * @var string
     */
    protected $_code = DataHelper::METHOD_CODE;

    /**
     * Indicates this method uses a gateway (remote API).
     *
     * @var bool
     */
    protected $_isGateway = true;

    /**
     * Whether authorisation is supported.
     *
     * @var bool
     */
    protected $_canAuthorize = true;

    /**
     * Whether capture is supported.
     *
     * @var bool
     */
    protected $_canCapture = true;

    /**
     * Whether refunds are supported.
     *
     * @var bool
     */
    protected $_canRefund = true;

    /**
     * Whether partial refunds are supported.
     *
     * @var bool
     */
    protected $_canRefundInvoicePartial = true;

    /**
     * Module data helper for configuration, logging and utilities.
     *
     * @var \Lyranetwork\SogecommerceEmbedded\Helper\Data
     */
    protected $dataHelper;

    /**
     * @var \Magento\Customer\Api\CustomerRepositoryInterface
     */
    protected $customerRepository;

    /**
     * Checkout helper for building cart-related payloads.
     *
     * @var \Lyranetwork\SogecommerceEmbedded\Helper\Checkout
     */
    protected $checkoutHelper;

    /**
     * @var \Lyranetwork\SogecommerceEmbedded\Helper\Refund
     */
    protected $refundHelper;

    /**
     * @var \Magento\Framework\Message\ManagerInterface
     */
    protected $messageManager;

    /**
     * @var \Magento\Backend\Model\Auth\Session
     */
    protected $authSession;

    /**
     * PaymentMethod constructor.
     *
     * @param \Magento\Framework\Model\Context $context
     * @param \Magento\Framework\Registry $registry
     * @param \Magento\Framework\Api\ExtensionAttributesFactory $extensionFactory
     * @param \Magento\Framework\Api\AttributeValueFactory $customAttributeFactory
     * @param \Magento\Payment\Helper\Data $paymentData
     * @param \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig
     * @param \Magento\Payment\Model\Method\Logger $logger
     * @param \Lyranetwork\SogecommerceEmbedded\Helper\Data $dataHelper
     * @param \Lyranetwork\SogecommerceEmbedded\Helper\Checkout $checkoutHelper
     * @param \Lyranetwork\SogecommerceEmbedded\Helper\Refund $refundHelper
     * @param \Magento\Framework\Message\ManagerInterface $messageManager
     * @param \Magento\Backend\Model\Auth\Session authSession
     * @param \Magento\Framework\Locale\ResolverInterface $localeResolver
     * @param \Magento\Customer\Api\CustomerRepositoryInterface $customerRepository
     * @param \Magento\Framework\Model\ResourceModel\AbstractResource|null $resource
     * @param \Magento\Framework\Data\Collection\AbstractDb|null $resourceCollection
     * @param array $data
     */
    public function __construct(
        \Magento\Framework\Model\Context $context,
        \Magento\Framework\Registry $registry,
        \Magento\Framework\Api\ExtensionAttributesFactory $extensionFactory,
        \Magento\Framework\Api\AttributeValueFactory $customAttributeFactory,
        \Magento\Payment\Helper\Data $paymentData,
        \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig,
        \Magento\Payment\Model\Method\Logger $logger,
        \Lyranetwork\SogecommerceEmbedded\Helper\Data $dataHelper,
        \Lyranetwork\SogecommerceEmbedded\Helper\Checkout $checkoutHelper,
        \Lyranetwork\SogecommerceEmbedded\Helper\Refund $refundHelper,
        \Magento\Framework\Message\ManagerInterface $messageManager,
        \Magento\Backend\Model\Auth\Session $authSession,
        \Magento\Framework\Locale\ResolverInterface $localeResolver,
        \Magento\Customer\Api\CustomerRepositoryInterface $customerRepository,
        ?\Magento\Framework\Model\ResourceModel\AbstractResource $resource = null,
        ?\Magento\Framework\Data\Collection\AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct(
            $context,
            $registry,
            $extensionFactory,
            $customAttributeFactory,
            $paymentData,
            $scopeConfig,
            $logger,
            $resource,
            $resourceCollection,
            $data
        );

        $this->dataHelper = $dataHelper;
        $this->localeResolver = $localeResolver;
        $this->customerRepository = $customerRepository;
        $this->checkoutHelper = $checkoutHelper;
        $this->refundHelper = $refundHelper;
        $this->messageManager = $messageManager;
        $this->authSession = $authSession;
    }

    /**
     * Build the IPN target URL from configuration value.
     *
     * @return string
     */
    protected function getNotifyUrl(): string
    {
        return $this->dataHelper->getNotifyUrl();
    }

    /**
     * Whether the payment method is available for the given quote.
     *
     * @param null|\Magento\Quote\Api\Data\CartInterface $quote
     * @return bool
     */
    public function isAvailable(?\Magento\Quote\Api\Data\CartInterface $quote = null): bool
    {
        if (! parent::isAvailable($quote)) {
            return false;
        }

        $amount = $quote ? $quote->getBaseGrandTotal() : null;
        if (! $amount) {
            return true;
        } elseif ($amount <= 0) {
            return false;
        }

        return true;
    }

    /**
     * Method that will be executed instead of authorize or capture if flag isInitializeNeeded set to true.
     *
     * @param string $paymentAction
     * @param object $stateObject
     *
     * @return $this
     */
    public function initialize($paymentAction, $stateObject)
    {
        $this->dataHelper->log("Initialize payment called with action $paymentAction.");

        if ($paymentAction !== \Magento\Payment\Model\Method\AbstractMethod::ACTION_AUTHORIZE) {
            return;
        }

        $order = $this->getInfoInstance()->getOrder();
        $order->setCanSendNewEmailFlag(false);

        $stateObject->setState(\Magento\Sales\Model\Order::STATE_PENDING_PAYMENT);
        $stateObject->setStatus('pending_payment');
        $stateObject->setIsNotified(false);

        $this->dataHelper->log("Order #{$order->getIncrementId()} has been placed.");
        $this->dataHelper->getCheckout()->setData(\Lyranetwork\SogecommerceEmbedded\Helper\Data::LAST_REAL_ID, $order->getIncrementId());
        $this->dataHelper->log('Saving last real order ID in session: ' . $order->getIncrementId());

        return $this;
    }

    /**
     * Creates or reuses a REST API form token for the current quote.
     *
     * @param bool $renew Force token recreation even if cart did not change
     * @return string|false The token value or false on failure
     */
    public function getFormToken(bool $renew = false)
    {
        $quote = $this->dataHelper->getCheckoutQuote();

        if (! $quote || ! $quote->getId()) {
            $this->dataHelper->log('Cannot create a form token. Empty quote passed.');

            return false;
        }

        // Amount in current order currency.
        if ($quote->getGrandTotal() <= 0) {
            $this->dataHelper->log('Cannot create a form token. Invalid amount passed.');

            return false;
        }

        $params = $this->getTokenDataForQuote($quote);

        $tokenDataName = PaymentHelper::TOKEN_DATA;
        $tokenName = PaymentHelper::TOKEN;

        if ($renew) {
            $quote->getPayment()->unsAdditionalInformation($tokenDataName);
            $quote->getPayment()->unsAdditionalInformation($tokenName);
        } else {
            $lastTokenData = $quote->getPayment()->getAdditionalInformation($tokenDataName);
            $lastToken = $quote->getPayment()->getAdditionalInformation($tokenName);

            $tokenData = base64_encode(serialize($params));
            if ($lastToken && $lastTokenData && ($lastTokenData === $tokenData)) {
                // Cart data does not change from last payment attempt, do not re-create payment token.
                $this->dataHelper->log("Cart data did not change since last payment attempt, use last created token for quote #{$quote->getId()}.");
                return $lastToken;
            }
        }

        $this->dataHelper->log("Creating form token for quote #{$quote->getId()} with parameters: {$params}");

        return $this->createToken($params, $quote->getId(), $quote);
    }

    /**
     * Create a REST API form token for a placed order.
     *
     * @param \Magento\Sales\Api\Data\OrderInterface|\Magento\Sales\Model\Order $order
     * @return string|false The token value or false on failure
     */
    public function getTokenForOrder($order)
    {
        if (! $order) {
            $this->dataHelper->log('Cannot create a form token. Invalid order passed.');

            return false;
        }

        if (! $order->getIncrementId() || ! $order->getId()) {
            $this->dataHelper->log('Cannot create a form token. IncrementId or orderId is empty.');

            return false;
        }

        // Amount in current order currency.
        if ($order->getGrandTotal() <= 0) {
            $this->dataHelper->log('Cannot create a form token. Invalid amount passed.');

            return false;
        }

        $params = $this->getTokenDataForOrder($order);
        $this->dataHelper->log("Creating form token for order #{$order->getIncrementId()} with parameters: {$params}");

        return $this->createToken($params, $order->getIncrementId());
    }

    /**
     * Create a REST API token scoped to a customer account (wallet management).
     *
     * @param \Magento\Customer\Api\Data\CustomerInterface|\Magento\Customer\Model\Customer $customer Customer object
     *
     * @return string|false The token value or false on failure
     */
    public function getAccountToken($customer)
    {
        $customerId = $customer->getId();

        $params = $this->getAccountTokenData($customer);
        $this->dataHelper->log("Creating form token for customer #{$customerId} with parameters: {$params}");

        return $this->createToken($params, $customerId, null, 'CreateToken');
    }

    /**
     * Refund money.
     *
     * @param \Magento\Payment\Model\InfoInterface $payment
     * @param float $amount
     * @return Lyranetwork\SogecommerceEmbedded\Model\PaymentMethod
     */
    public function refund(\Magento\Payment\Model\InfoInterface $payment, $amount)
    {
        // Clear all messages in session.
        $this->messageManager->getMessages(true);

        if ($amount <= 0) {
            throw new \Magento\Framework\Exception\LocalizedException(__('Invalid amount for refund.'));
        }

        $order = $payment->getOrder();
        $storeId = $order->getStore()->getId();

        try {
            $commentText = $this->getUserInfo();
            foreach ($payment->getCreditmemo()->getComments() as $comment) {
                $commentText .= '; ' . $comment->getComment();
            }

            $currencyCode = $order->getOrderCurrencyCode();

            $sogecommerceOrderInfo = new SogecommerceOrderInfo();
            $sogecommerceOrderInfo->setOrderRemoteId($order->getIncrementId());
            $sogecommerceOrderInfo->setOrderId($order->getIncrementId());
            $sogecommerceOrderInfo->setOrderReference($order->getIncrementId());
            $sogecommerceOrderInfo->setOrderCurrencyIsoCode($currencyCode);
            $sogecommerceOrderInfo->setOrderCurrencySign($currencyCode);
            $sogecommerceOrderInfo->setOrderUserInfo($commentText);

            $refundApi = new SogecommerceRefund(
                $this->refundHelper->setPayment($payment),
                $this->dataHelper->getPrivateKey($storeId),
                DataHelper::getDefault("REST_URL"),
                $this->dataHelper->getShopId($storeId),
                'Magento'
            );

            // Do online refund.
            $order->setPayment($payment);
            $refundApi->refund($sogecommerceOrderInfo, $amount);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }

        $order->save();
        $this->dataHelper->log("Refunded order #{$order->getIncrementId()} has been saved.");

        return $this;
    }

    /**
     * Call the Sogecommerce REST API to create a form token and persist it to the quote when provided.
     *
     * @param string|false             $params      JSON-encoded REST API payload
     * @param int|string               $objectId    Identifier used in log messages (quote ID or order increment ID)
     * @param \Magento\Quote\Model\Quote|null $quote Quote to store the token in (null for order-based tokens)
     * @param string                   $webService  REST API web-service endpoint (default: 'CreatePayment')
     *
     * @return string|false The form token value or false on failure
     */
    private function createToken($params, $objectId = '', $quote = null, $webService = 'CreatePayment')
    {
        try {
            // Perform our request.
            $client = new SogecommerceRestApi(
                DataHelper::getDefault("REST_URL"),
                $this->dataHelper->getShopId(),
                $this->dataHelper->getPrivateKey()
            );

            $response = $client->post('V4/Charge/' . $webService, $params);

            if ($response['status'] !== 'SUCCESS') {
                $msg = "Error while creating form token for object with ID #" . $objectId . ": " . $response['answer']['errorMessage'] . ' (' . $response['answer']['errorCode'] . ').';
                $frontMsg = __("Error while processing the payment request : %1 (%2).", $response['answer']['errorMessage'], $response['answer']['errorCode'])->render();

                if (isset($response['answer']['detailedErrorMessage']) && ! empty($response['answer']['detailedErrorMessage'])) {
                    $msg .= ' Detailed message: ' . $response['answer']['detailedErrorMessage'] .' (' . $response['answer']['detailedErrorCode'] . ').';
                    $frontMsg .= __(" Detailed message: %3 (%4).", $response['answer']['detailedErrorMessage'], $response['answer']['detailedErrorCode'])->render();
                }

                $this->dataHelper->log($msg, \Psr\Log\LogLevel::WARNING);

                if ($quote) {
                    $quote->getPayment()->setAdditionalInformation(PaymentHelper::REST_ERROR_MESSAGE, $frontMsg);
                }

                return false;
            }

            $token = $response['answer']['formToken'];

            if ($quote) {
                $tokenData = base64_encode(serialize($params));

                $quote->getPayment()->setAdditionalInformation(PaymentHelper::TOKEN_DATA, $tokenData);
                $quote->getPayment()->setAdditionalInformation(PaymentHelper::TOKEN, $token);

                $quote->getPayment()->save();
            }

            $this->dataHelper->log("Form token created successfully for object with ID #{$objectId}.");

            return $token;
        } catch (\Exception $e) {
            $this->dataHelper->log("Error while creating form token for object with ID #{$objectId}.");
            $this->dataHelper->log($e->getMessage(), \Psr\Log\LogLevel::ERROR);

            return false;
        }
    }

    /**
     * Build the REST API payload for creating a form token for a quote.
     *
     * @param \Magento\Quote\Api\Data\CartInterface|\Magento\Quote\Model\Quote $quote
     * @return string|false JSON-encoded payload or false on failure
     */
    private function getTokenDataForQuote($quote)
    {
        $amount = $quote->getGrandTotal();
        $currency = SogecommerceApi::findCurrencyByAlphaCode($quote->getQuoteCurrencyCode());
        if (! $currency) {
            $this->dataHelper->log('Cannot create a form token. Unsupported currency passed.');

            return false;
        }

        $billingAddress = $quote->getBillingAddress();

        $data = [
            'orderId' => $quote->getId(),
            'customer' => [
                'email' => $quote->getCustomerEmail() ?? $billingAddress->getEmail(),
                'reference' => $quote->getCustomer()->getId() ?? '',
                'billingDetails' => [
                    'language' => strtoupper($this->dataHelper->getLanguage()),
                    'title' => $billingAddress->getPrefix() ?? '',
                    'firstName' => $billingAddress->getFirstname() ?? '',
                    'lastName' => $billingAddress->getLastname() ?? '',
                    'address' => implode(' ', $billingAddress->getStreet()) ?? '',
                    'zipCode' => $billingAddress->getPostcode() ?? '',
                    'city' => $billingAddress->getCity() ?? '',
                    'state' => $billingAddress->getRegion() ?? '',
                    'phoneNumber' => $billingAddress->getTelephone() ?? '',
                    'cellPhoneNumber' => $billingAddress->getTelephone() ?? '',
                    'country' => $billingAddress->getCountryId() ?? '',
                    'category' => 'PRIVATE'
                ]
            ],
            'transactionOptions' => [
                'cardOptions' => [
                    'paymentSource' => 'EC'
                ]
            ],
            'ipnTargetUrl' => $this->getNotifyUrl(),
            'contrib' => $this->dataHelper->getContrib(),
            'currency' => $currency->getAlpha3(),
            'amount' => $currency->convertAmountToInteger($amount),
            'metadata' => [
                'quoteId' => $quote->getId()
            ]
        ];

        // Set shipping info.
        if (($shippingAddress = $quote->getShippingAddress()) && is_object($shippingAddress)) {
            $data['customer']['shippingDetails'] = $this->getShippingAddressData($shippingAddress);
        }

        $customer = $quote->getCustomerId() ? $this->customerRepository->getById($quote->getCustomerId()) : null;
        if ($customer && $this->dataHelper->isOneClickActive()) {
            $data['formAction'] = 'CUSTOMER_WALLET';
        }

        return json_encode($data);
    }


    /**
     * Build the REST API payload for creating a form token for an order.
     *
     * @param \Magento\Sales\Api\Data\OrderInterface|\Magento\Sales\Model\Order $order
     * @return string|false JSON-encoded payload or false on failure
     */
    private function getTokenDataForOrder($order)
    {
        $amount = $order->getGrandTotal();
        $currency = SogecommerceApi::findCurrencyByAlphaCode($order->getOrderCurrencyCode());
        if (! $currency) {
            $currency = SogecommerceApi::findCurrencyByAlphaCode($order->getBaseCurrencyCode());
            $amount = $order->getBaseGrandTotal();
        }

        if (! $currency) {
            $this->dataHelper->log('Cannot create a form token. Unsupported currency passed.');

            return false;
        }

        $billingAddress = $order->getBillingAddress();

        $data = [
            'orderId' => $order->getIncrementId(),
            'customer' => [
                'email' => $order->getCustomerEmail() ?? $billingAddress->getEmail(),
                'reference' => $order->getCustomerId() ?? '',
                'billingDetails' => [
                    'language' => strtoupper($this->dataHelper->getLanguage()),
                    'title' => $billingAddress->getPrefix() ?? '',
                    'firstName' => $billingAddress->getFirstname() ?? '',
                    'lastName' => $billingAddress->getLastname() ?? '',
                    'address' => implode(' ', $billingAddress->getStreet()) ?? '',
                    'zipCode' => $billingAddress->getPostcode() ?? '',
                    'city' => $billingAddress->getCity() ?? '',
                    'state' => $billingAddress->getRegion() ?? '',
                    'phoneNumber' => $billingAddress->getTelephone() ?? '',
                    'cellPhoneNumber' => $billingAddress->getTelephone() ?? '',
                    'country' => $billingAddress->getCountryId() ?? '',
                    'category' => 'PRIVATE'
                ]
            ],
            'transactionOptions' => [
                'cardOptions' => [
                    'paymentSource' => 'EC'
                ]
            ],
            'ipnTargetUrl' => $this->getNotifyUrl(),
            'contrib' =>  $this->dataHelper->getContrib(),
            'currency' => $currency->getAlpha3(),
            'amount' => $currency->convertAmountToInteger($amount)
        ];

        // Set shipping info.
        if (($shippingAddress = $order->getShippingAddress()) && is_object($shippingAddress)) {
            $data['customer']['shippingDetails'] = $this->getShippingAddressData($shippingAddress);
        }

        // Set Number of attempts in case of rejected payment.
        $activeModel = $this->dataHelper->getActiveModel();
        $restAttempts = $activeModel['shopConfig']['wsData']['transactionOptions']['cardOptions']['retry'] ?? null;
        if (is_numeric($restAttempts)) {
            $data['transactionOptions']['cardOptions']['retry'] = $restAttempts;
        }

        $customer = $order->getCustomerId() ? $this->customerRepository->getById($order->getCustomerId()) : null;
        if ($customer && $this->dataHelper->isOneClickActive()) {
            $data['formAction'] = 'CUSTOMER_WALLET';
        }

        $this->checkoutHelper->setCartData($order, $data);

        return json_encode($data);
    }

    /**
     * Build a user-info comment string containing the admin username and IP address.
     *
     * Used when creating refund comments in the order history.
     *
     * @return string Formatted user info string
     */
    protected function getUserInfo()
    {
        $commentText = $this->authSession->getUser() ? 'Magento user: ' . $this->authSession->getUser()->getUsername() : 'Unknown user';
        $commentText .= '; IP address: ' . $this->dataHelper->getIpAddress();

        return $commentText;
    }

    /**
     * Get shipping address details.
     *
     * @param object $address ShippingAddress
     * @return array $data
     */
    private function getShippingAddressData($address): array
    {
        return [
            'firstName' => $address->getFirstname() ?? '',
            'lastName' => $address->getLastname() ?? '',
            'address' => $address->getStreetLine(1) ?? '',
            'address2' => $address->getStreetLine(2) ?? '',
            'zipCode' => $address->getPostcode() ?? '',
            'city' => $address->getCity() ?? '',
            'state' => $address->getRegion() ?? '',
            'phoneNumber' => $address->getTelephone() ?? '',
            'country' => $address->getCountryId() ?? '',
            'category' => 'PRIVATE',
            'shippingMethod' => 'PACKAGE_DELIVERY_COMPANY',
            'shippingSpeed' => 'STANDARD'
        ];
    }

    /**
     * Build the REST API payload for creating a wallet/account token for a customer.
     *
     * @param \Magento\Customer\Api\Data\CustomerInterface|\Magento\Customer\Model\Customer $customer Customer object
     *
     * @return string|false JSON-encoded payload or false on failure
     */
    private function getAccountTokenData($customer)
    {
        $currency = $this->dataHelper->getCurrentStore()->getCurrentCurrencyCode();

        $data = [
            'formAction' => 'CUSTOMER_WALLET',
            'customer' => [
                'email' => $customer->getEmail(),
                'reference' => $customer->getId()
            ],
            'contrib' => $this->dataHelper->getContrib(),
            'currency' => $currency,
            'metadata' => [
                'storeId' => $this->dataHelper->getCurrentStore()->getId(),
                'fromAccount' => true
            ]
        ];

        $billingAddress = $customer->getDefaultBillingAddress();
        if ($billingAddress) {
            $data['customer']['billingDetails'] = [
                'firstName' => $billingAddress->getFirstname() ?? '',
                'lastName' => $billingAddress->getLastname() ?? '',
                'address' => $billingAddress->getStreetLine(1) ?? '',
                'address2' => $billingAddress->getStreetLine(2) ?? '',
                'zipCode' => $billingAddress->getPostcode() ?? '',
                'city' => $billingAddress->getCity() ?? '',
                'state' => $billingAddress->getRegion() ?? '',
                'phoneNumber' => $billingAddress->getTelephone() ?? '',
                'country' => $billingAddress->getCountryId() ?? ''
            ];
        }

        return json_encode($data);
    }
}