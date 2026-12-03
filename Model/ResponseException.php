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

/**
 * Exception thrown when an invalid or unexpected payment gateway response is received.
 *
 * Used throughout the payment response and IPN processing pipeline to signal
 * that the gateway answer cannot be processed and the current operation should abort.
 */
class ResponseException extends \Exception
{
}