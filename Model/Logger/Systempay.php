<?php
/**
 * Copyright © Lyra Network.
 * This file is part of Systempay plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */

namespace Lyranetwork\SystempayEmbedded\Model\Logger;

/**
 * Logger dedicated to the Systempay module.
 *
 * Thin extension of Monolog's base logger to allow type-hinting and
 * configuration within Magento DI for the module.
 */
class Systempay extends \Monolog\Logger
{
}