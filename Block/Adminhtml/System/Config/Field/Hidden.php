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

/**
 * Custom renderer for a hidden field in configuration that does not render the table row.
 */
class Hidden extends Field
{
    /**
     * Renders only the raw element HTML, omitting the standard table-row wrapper.
     *
     * @param AbstractElement $element Form element to render
     *
     * @return string Rendered element HTML without row wrapper
     */
    public function render(AbstractElement $element): string
    {
        return $this->_getElementHtml($element);
    }

    /**
     * Returns the raw element HTML without any wrapping markup.
     *
     * @param AbstractElement $element Form element to render
     *
     * @return string Raw element HTML
     */
    protected function _getElementHtml(AbstractElement $element): string
    {
        return $element->getElementHtml();
    }
}