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
 * Custom renderer for the module information field.
 */
class PluginMetadata extends Field
{
    /**
     * @var string
     */
    protected $_template = 'Lyranetwork_SogecommerceEmbedded::system/config/field/plugin_metadata.phtml';

    /**
     * @param \Magento\Backend\Block\Template\Context $context
     * @param array $data
     */
    public function __construct(
        \Magento\Backend\Block\Template\Context $context,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Render the custom plugin metadata field HTML.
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
     * Returns the current plugin version string.
     *
     * @return string Plugin version (e.g. "1.0.0")
     */
    public function getModuleVersion(): string
    {
        return Data::getDefault('PLUGIN_VERSION');
    }

    /**
     * Returns the formatted support e-mail link(s) for the module.
     *
     * @return string HTML-formatted support e-mail string
     */
    public function getSupportEmail(): string
    {
        return \Lyranetwork\SogecommerceEmbedded\Model\Api\Form\Api::formatSupportEmails(Data::getDefault('SUPPORT_EMAIL'), __("client support"));
    }

    /**
     * Returns the list of documentation links for all supported languages.
     *
     * Each entry contains 'label' (language name) and 'url' (documentation URL).
     *
     * @return array<int, array{label: string, url: string}>
     */
    public function getDocumentationLinks(): array
    {
        // Get documentation links.
        $languages = [
            'fr' => 'Français',
            'en' => 'English',
            'es' => 'Español',
            'pt' => 'Português'
            // Complete when other languages are managed.
        ];

        $links = [];
        $docUris = \Lyranetwork\SogecommerceEmbedded\Model\Api\Form\Api::getOnlineDocUri();
        foreach ($docUris as $lang => $docUri) {
            $label = $languages[$lang] ?? $lang;
            $links[] = [
                'label' => $label,
                'url' => $docUri . 'magento2_embedded/sitemap.html'
            ];
        }

        return $links;
    }
}