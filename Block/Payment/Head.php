<?php
/**
 * Copyright © Lyra Network.
 * This file is part of Sogecommerce plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */

namespace Lyranetwork\SogecommerceEmbedded\Block\Payment;

use Lyranetwork\SogecommerceEmbedded\Helper\Data;
use Lyranetwork\SogecommerceEmbedded\Model\Api\Form\Api as SogecommerceApi;

/**
 * Block that exposes configuration for the embedded payment form to the head template.
 */
class Head extends \Magento\Framework\View\Element\Template
{
    /**
     * @var Data
     */
    private $dataHelper;

    /**
     * @param \Magento\Framework\View\Element\Template\Context $context Template context
     * @param Data $dataHelper Module data helper
     * @param array $data Additional block data
     */
    public function __construct(
        \Magento\Framework\View\Element\Template\Context $context,
        Data $dataHelper,
        array $data = []
    ) {
        $this->dataHelper = $dataHelper;

        parent::__construct($context, $data);
    }

    /**
     * Returns the base URL for static Sogecommerce resources.
     *
     * @return string
     */
    public function getStaticUrl(): string
    {
        return Data::getDefault("STATIC_URL");
    }

    /**
     * Returns the public API key for the current context.
     *
     * @return string
     */
    public function getPublicKey(): string
    {
        return $this->dataHelper->getPublicKey();
    }

    /**
     * Placeholder for return URL (if used by templates).
     *
     * @return string
     */
    public function getReturnUrl(): string
    {
        return $this->dataHelper->getReturnUrl();
    }

    /**
     * Determines the language to be used by the embedded form.
     *
     * @return string Two-letter ISO language code
     */
    public function getLanguage(): string
    {
        return $this->dataHelper->getLanguage();
    }

    /**
     * Returns the name of the current embedded form theme.
     *
     * @return string
     */
    public function getTheme(): string
    {
        $activeModel = $this->dataHelper->getActiveModel();

        return $activeModel != null ? ($activeModel['inteConfig']['theme']['name'] ?? Data::getDefault("THEME")) : Data::getDefault("THEME");
    }
}