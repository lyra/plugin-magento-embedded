<?php
/**
 * Copyright © Lyra Network.
 * This file is part of Sogecommerce plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */

namespace Lyranetwork\SogecommerceEmbedded\Block\Customer;

use Lyranetwork\SogecommerceEmbedded\Helper\Data as DataHelper;
use Lyranetwork\SogecommerceEmbedded\Model\PaymentMethod;

class Wallet extends \Magento\Vault\Block\Customer\CreditCards
{
    /**
     * @var DataHelper
     */
    private $dataHelper;

    /**
     * @var PaymentMethod
     */
    private $method;

    /**
     * @var \Magento\Customer\Model\Session
     */
    private $customerSession;

    /**
     * @param \Magento\Framework\View\Element\Template\Context $context              Template context
     * @param \Magento\Vault\Model\CustomerTokenManagement      $customerTokenManagement Vault token management
     * @param \Magento\Customer\Model\Session                   $customerSession       Customer session
     * @param DataHelper                                        $dataHelper            Module data helper
     * @param PaymentMethod                                     $method                Payment method service
     * @param array<string, mixed>                              $data                  Additional block data
     */
    public function __construct(
        \Magento\Framework\View\Element\Template\Context $context,
        \Magento\Vault\Model\CustomerTokenManagement $customerTokenManagement,
        \Magento\Customer\Model\Session $customerSession,
        DataHelper $dataHelper,
        PaymentMethod $method,
        array $data = []
    ) {
        parent::__construct($context, $customerTokenManagement);

        $this->customerSession = $customerSession;
        $this->dataHelper = $dataHelper;
        $this->method = $method;
    }

    /**
     * Return the account wallet token for the current logged-in customer.
     *
     * Returns null when one-click/wallet is not active or the customer is not
     * logged in.
     *
     * @return string|null Wallet token or null when unavailable
     */
    public function getAccountToken(): ?string
    {
        if (! $this->useCustomerWallet()) {
            return null;
        }

        return $this->method->getAccountToken($this->customerSession->getCustomer());
    }

    /**
     * Return the active model form configuration or null when none is configured.
     *
     * @return array<string, mixed>|null Active form configuration or null
     */
    public function getFormConfig(): ?array
    {
        $activeModel = $this->dataHelper->getActiveModel();

        return $activeModel['formConfig'] ?? null;
    }

    /**
     * Determine whether the customer wallet feature should be used.
     *
     * Returns false when the customer is not logged in or one-click is disabled.
     *
     * @return bool
     */
    private function useCustomerWallet(): bool
    {
        $customer = $this->dataHelper->getCurrentCustomer($this->customerSession);
        if (! $customer || ! $this->dataHelper->isOneClickActive()) {
            return false;
        }

        return true;
    }
}