<?php
/**
 * Copyright © Lyra Network.
 * This file is part of Sogecommerce plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */
namespace Lyranetwork\SogecommerceEmbedded\Setup;

use Magento\Framework\Setup\InstallDataInterface;
use Magento\Framework\Setup\ModuleContextInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Customer\Setup\CustomerSetupFactory;
use Magento\Customer\Model\Customer;

/**
 * @codeCoverageIgnore
 */
class InstallData implements InstallDataInterface
{
    /**
     * Install module data: create custom order statuses and empty the module log file.
     *
     * @param ModuleDataSetupInterface $setup   Module setup helper
     * @param ModuleContextInterface   $context Module context (provides current version info)
     *
     * @return void
     */
    public function install(ModuleDataSetupInterface $setup, ModuleContextInterface $context)
    {
        // Prepare database for install.
        $setup->startSetup();

        /**
         * Add gateway customised statuses.
         */
        $connection = $setup->getConnection();

        $select = $connection->select()
            ->from($setup->getTable('sales_order_status'), 'COUNT(*)')
            ->where('status = ?', 'sogecommerce_embedded_to_validate');
        $result = $connection->fetchOne($select);
        if ($result) {
            $count = (int) $result;
        } else {
            $count = 0;
        }

        if ($count === 0) {
            $connection->insert(
                $setup->getTable('sales_order_status'),
                [
                    'status' => 'sogecommerce_embedded_to_validate',
                    'label' => 'To validate payment'
                ]
            );

            $connection->insert(
                $setup->getTable('sales_order_status_state'),
                [
                    'status' => 'sogecommerce_embedded_to_validate',
                    'state' => 'payment_review',
                    'is_default' => 0
                ]
            );
        }

        /**
         * Empty log file.
         */
        $logFileName = BP . '/var/log/sogecommerce_embedded.log';
        if (file_exists($logFileName)) {
            $f = fopen($logFileName, 'w'); // Just for emptying module log file.
            fclose($f);
        }

        // Prepare database after install.
        $setup->endSetup();
    }
}
