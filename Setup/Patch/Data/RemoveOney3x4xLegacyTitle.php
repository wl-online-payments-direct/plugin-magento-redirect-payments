<?php
declare(strict_types=1);

namespace Worldline\RedirectPayment\Setup\Patch\Data;

use Magento\Framework\App\Cache\Manager;
use Magento\Framework\App\Cache\Type\Config as CacheTypeConfig;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Worldline\PaymentCore\Api\Data\PaymentProductsDetailsInterface;

class RemoveOney3x4xLegacyTitle implements DataPatchInterface
{
    /**
     * @var Manager
     */
    private $cacheManager;

    /**
     * @var ModuleDataSetupInterface
     */
    private $moduleDataSetup;

    public function __construct(
        Manager $cacheManager,
        ModuleDataSetupInterface $moduleDataSetup
    ) {
        $this->cacheManager = $cacheManager;
        $this->moduleDataSetup = $moduleDataSetup;
    }

    public function apply(): RemoveOney3x4xLegacyTitle
    {
        $connection = $this->moduleDataSetup->getConnection();
        $connection->startSetup();

        $deletedRows = $connection->delete(
            $this->moduleDataSetup->getTable('core_config_data'),
            [
                'path = ?' => MoveSettingsForPaymentProducts::GENERAL_RP_PATH
                    . PaymentProductsDetailsInterface::ONEY_3X_4X_LEGACY_PRODUCT_ID . '/title'
            ]
        );
        if ($deletedRows) {
            $this->cacheManager->clean([CacheTypeConfig::TYPE_IDENTIFIER]);
        }

        $connection->endSetup();
        return $this;
    }

    public static function getDependencies(): array
    {
        return [
            MigrateOney3x4xTo5148::class,
        ];
    }

    public function getAliases(): array
    {
        return [];
    }
}
