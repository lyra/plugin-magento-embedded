<?php
/**
 * Copyright © Lyra Network.
 * This file is part of Sogecommerce plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */

namespace Lyranetwork\SogecommerceEmbedded\Controller\Plugin;

/**
 * Class: CsrfValidator
 *
 * Bypass CSRF check for return and IPN URLs to avoid Form Key validation errors. Signature verification is used to check data integrity.
 * To insure backwards compatibility, CsrfAwareActionInterface cannot be used.
 */
class CsrfValidator
{
    /**
     * Signature verification is used instead of form-key validation for these
     * endpoints to ensure data integrity.
     *
     * @param \Magento\Framework\App\Request\CsrfValidator $subject  Original CSRF validator instance
     * @param \Closure                                     $proceed  Callable to the original validate method
     * @param \Magento\Framework\App\RequestInterface      $request  Current HTTP request
     * @param \Magento\Framework\App\ActionInterface       $action   Current action
     *
     * @return void
     */
    public function aroundValidate(
        $subject,
        \Closure                                   $proceed,
        \Magento\Framework\App\RequestInterface    $request,
        \Magento\Framework\App\ActionInterface     $action
    ) {
        $moduleName = $request->getModuleName();
        $controllerName = $request->getControllerName();
        $actionName = $request->getActionName();

        if ($moduleName === 'sogecommerce_embedded' && $controllerName ==='payment' && in_array($actionName, ['notify', 'response'])) {
            return; // Skip CSRF check.
        }

        $proceed($request, $action); // Proceed Magento 2 core.
    }
}
