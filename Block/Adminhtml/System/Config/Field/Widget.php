<?php
/**
 * Copyright © Lyra Network.
 * This file is part of Sogecommerce plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */

namespace Lyranetwork\SogecommerceEmbedded\Block\Adminhtml\System\Config\Field;

use Lyranetwork\SogecommerceEmbedded\Helper\Data;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

/**
 * Custom renderer for the widget configuration field.
 */
class Widget extends Field
{
    /**
     * @var string
     */
    protected $_template = 'Lyranetwork_SogecommerceEmbedded::system/config/field/widget.phtml';

    /**
     * @var \Lyranetwork\SogecommerceEmbedded\Helper\Data
     */
    protected $dataHelper;

    /**
     * @param \Magento\Backend\Block\Template\Context $context
     * @param \Lyranetwork\SogecommerceEmbedded\Helper\Data $helper
     * @param array $data
     */
    public function __construct(
        \Magento\Backend\Block\Template\Context $context,
        \Lyranetwork\SogecommerceEmbedded\Helper\Data $dataHelper,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->dataHelper = $dataHelper;
    }

    /**
     * Render the custom widget field HTML and suppress the default element comment.
     *
     * @param AbstractElement $element Form element to render
     *
     * @return string Rendered HTML
     */
    protected function _getElementHtml(AbstractElement $element): string
    {
        $this->setElement($element);
        $html = $this->_toHtml();
        $element->unsComment();

        return $html;
    }

    /**
     * Returns the label for the "configure payment form" button.
     *
     * @return string Translated button label
     */
    public function getButtonLabel(): string
    {
        return __('Configure the payment form');
    }

    /**
     * Returns the description text shown below the widget configuration button.
     *
     * @return string Translated description
     */
    public function getDescriptionText(): string
    {
        return __('Configure your payment form in real time with our intuitive tool. Adjust colors, fonts and fields via a visual interface, and immediately preview the result on all devices. Simple and efficient, it speeds up validation and deployment while guaranteeing an optimal user experience.');
    }

    /**
     * Returns the base URL for Sogecommerce static resources.
     *
     * @return string Static resources base URL
     */
    public function getStaticUrl(): string
    {
        return Data::getDefault('STATIC_URL');
    }

    /**
     * Returns the base epsilon resource URL.
     *
     * @return string Epsilon base URL
     */
    public function getEpsilonUrl(): string
    {
        return Data::getEpsilonUrl();
    }

    /**
     * Returns the URL of the widget preview image.
     *
     * @return string Absolute URL to the widget-preview.webp image
     */
    public function getImageUrl(): string
    {
        return Data::getEpsilonUrl() . 'widget-preview.webp';
    }

    /**
     * Returns the HTML field name of the models/widget field in the configuration form.
     *
     * @return string Field name attribute value
     */
    public function getModelsFieldName(): string
    {
        $widgetField = $this->getElement()->getForm()->getElement('widget');
        if ($widgetField) {
            return $widgetField->getName();
        }

        return 'groups[sogecommerce_embedded][fields][models][value]';
    }

    /**
     * Returns the configured public key to initialize the widget.
     *
     * @return string
     */
    public function getPublicKey(): string
    {
        return $this->dataHelper->getPublicKey();
    }

    /**
     * Returns the current admin locale string (e.g. "en-US").
     *
     * @return string Locale code
     */
    public function getLocale(): string
    {
        return $this->dataHelper->getLocale();
    }
}