<?php
/**
 * Copyright © Lyra Network.
 * This file is part of Sogecommerce plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */

namespace Lyranetwork\SogecommerceEmbedded\Model\Logger\Handler;

/**
 * Monolog handler configuration for Sogecommerce module logs.
 *
 * Defines default log file and level used by the module logger.
 */
class Sogecommerce extends \Magento\Framework\Logger\Handler\Base
{
    /**
     * @var string
     */
    protected $fileName = '/var/log/sogecommerce_embedded.log';

    /**
     * @var int
     */
    protected $loggerType = \Monolog\Logger::INFO;
}