<?php
/**
 * Copyright © Lyra Network.
 * This file is part of Payty plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */

namespace Lyranetwork\PaytyEmbedded\Model\Logger\Handler;

/**
 * Monolog handler configuration for Payty module logs.
 *
 * Defines default log file and level used by the module logger.
 */
class Payty extends \Magento\Framework\Logger\Handler\Base
{
    /**
     * @var string
     */
    protected $fileName = '/var/log/payty_embedded.log';

    /**
     * @var int
     */
    protected $loggerType = \Monolog\Logger::INFO;
}