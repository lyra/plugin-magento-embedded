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

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

use Lyranetwork\SogecommerceEmbedded\Helper\Data as DataHelper;

/**
 * Custom renderer for the notify URL.
 */
class NotifyUrl extends Field
{
    /**
     * @var string
     */
    protected $_template = 'Lyranetwork_SogecommerceEmbedded::system/config/field/notify_url.phtml';

    /**
     * @var \Magento\Framework\Url
     */
    protected $_frontendUrlBuilder;

    /**
     * @var DataHelper
     */
    private $dataHelper;

    /**
     * @param \Magento\Backend\Block\Template\Context $context
     * @param \Magento\Framework\Url $frontendUrlBuilder
     * @param DataHelper $dataHelper
     * @param array $data
     */
    public function __construct(
        \Magento\Backend\Block\Template\Context $context,
        \Magento\Framework\Url $frontendUrlBuilder,
        DataHelper $dataHelper,
        array $data = []
    ) {
        $this->_frontendUrlBuilder = $frontendUrlBuilder;
        $this->dataHelper = $dataHelper;

        parent::__construct($context, $data);
    }

    /**
     * Unset some non-related element parameters.
     *
     * @param \Magento\Framework\Data\Form\Element\AbstractElement $element
     * @return string
     */
    public function render(AbstractElement $element): string
    {
        $element->unsScope()
            ->unsCanUseWebsiteValue()
            ->unsCanUseDefaultValue();

        return parent::render($element);
    }

    /**
     * Render the notify URL field HTML and suppress unused scope decorators.
     *
     * @param \Magento\Framework\Data\Form\Element\AbstractElement $element Form element to render
     *
     * @return string Rendered HTML
     */
    protected function _getElementHtml(\Magento\Framework\Data\Form\Element\AbstractElement $element): string
    {
        $this->setElement($element);
        $html = $this->_toHtml();
        $element->unsComment();

        return $html;
    }

    /**
     * Returns the absolute IPN notify URL for the current store.
     *
     * @return string Absolute notify URL
     */
    public function getNotifyUrl(): string
    {
        return $this->dataHelper->getNotifyUrl();
    }
}