<?php
/**
 * Copyright © Lyra Network.
 * This file is part of Izipay plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */

namespace Lyranetwork\MicuentawebEmbedded\Model\Logger\Handler;

/**
 * Monolog handler configuration for Micuentaweb module logs.
 *
 * Defines default log file and level used by the module logger.
 */
class Micuentaweb extends \Magento\Framework\Logger\Handler\Base
{
    /**
     * @var string
     */
    protected $fileName = '/var/log/micuentaweb_embedded.log';

    /**
     * @var int
     */
    protected $loggerType = \Monolog\Logger::INFO;
}