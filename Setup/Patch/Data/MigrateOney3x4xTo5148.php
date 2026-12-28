<?php
declare(strict_types=1);

namespace Worldline\RedirectPayment\Setup\Patch\Data;

use Magento\Framework\App\Cache\Manager;
use Magento\Framework\App\Cache\Type\Config as CacheTypeConfig;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Psr\Log\LoggerInterface;
use Worldline\PaymentCore\Api\Data\PaymentProductsDetailsInterface;

/**
 * Oney 3x-4x moved from the deprecated payment product 5110 (Thunes) to 5148 (direct Oney connection).
 *
 * Copies the merchant's 5110 settings to 5148 on every scope and disables 5110.
 * The payment option is not copied: Oney 3x-4x (5148) is sent without one.
 * The other 5110 rows are left in place; the 5110 method stays registered only for existing orders.
 */
class MigrateOney3x4xTo5148 implements DataPatchInterface
{
    /**
     * Setting that 5110 had and 5148 does not use
     */
    private const NOT_MIGRATED_FIELDS = ['oney3x4x_payment_option'];

    /**
     * @var Manager
     */
    private $cacheManager;

    /**
     * @var ModuleDataSetupInterface
     */
    private $moduleDataSetup;

    /**
     * @var LoggerInterface
     */
    private $logger;

    public function __construct(
        Manager $cacheManager,
        ModuleDataSetupInterface $moduleDataSetup,
        LoggerInterface $logger
    ) {
        $this->cacheManager = $cacheManager;
        $this->moduleDataSetup = $moduleDataSetup;
        $this->logger = $logger;
    }

    public function apply(): MigrateOney3x4xTo5148
    {
        $connection = $this->moduleDataSetup->getConnection();
        $connection->startSetup();

        $legacyRows = $this->getRowsByPathPrefix($this->getLegacyPathPrefix());
        if ($legacyRows && $this->copyRowsToNewProduct($legacyRows)) {
            $this->disableLegacyProduct();
            $this->cacheManager->clean([CacheTypeConfig::TYPE_IDENTIFIER]);
        }

        $connection->endSetup();
        return $this;
    }

    private function getRowsByPathPrefix(string $pathPrefix): array
    {
        $connection = $this->moduleDataSetup->getConnection();
        $select = $connection->select()
            ->from($this->moduleDataSetup->getTable('core_config_data'))
            ->where('path LIKE ?', $pathPrefix . '%');

        return $connection->fetchAll($select);
    }

    /**
     * Writes each 5110 value under the same setting name and scope for 5148.
     *
     * A row that already exists for 5148 is not overwritten, and the payment option is skipped.
     * Returns false when the settings could not be saved, so that 5110 is not disabled before 5148 has them.
     *
     * @param array $legacyRows
     * @return bool
     */
    private function copyRowsToNewProduct(array $legacyRows): bool
    {
        $existingKeys = [];
        foreach ($this->getRowsByPathPrefix($this->getNewPathPrefix()) as $row) {
            $existingKeys[$this->getRowKey($row)] = true;
        }

        $rowsToSave = [];
        foreach ($legacyRows as $row) {
            unset($row['config_id'], $row['updated_at']);
            $field = substr($row['path'], strlen($this->getLegacyPathPrefix()));
            $row['path'] = $this->getNewPathPrefix() . $field;
            if (in_array($field, self::NOT_MIGRATED_FIELDS, true) || isset($existingKeys[$this->getRowKey($row)])) {
                continue;
            }

            $rowsToSave[] = $row;
        }

        if (!$rowsToSave) {
            return true;
        }

        try {
            $this->moduleDataSetup->getConnection()
                ->insertMultiple($this->moduleDataSetup->getTable('core_config_data'), $rowsToSave);
        } catch (\Exception $exception) {
            $this->logger->error(
                'Oney 3x-4x settings were not copied from 5110 to 5148, 5110 stays enabled: '
                . $exception->getMessage()
            );
            return false;
        }

        return true;
    }

    private function disableLegacyProduct(): void
    {
        $this->moduleDataSetup->getConnection()->update(
            $this->moduleDataSetup->getTable('core_config_data'),
            ['value' => '0'],
            ['path = ?' => $this->getLegacyPathPrefix() . 'active']
        );
    }

    private function getRowKey(array $row): string
    {
        return $row['scope'] . '|' . $row['scope_id'] . '|' . $row['path'];
    }

    private function getLegacyPathPrefix(): string
    {
        return MoveSettingsForPaymentProducts::GENERAL_RP_PATH
            . PaymentProductsDetailsInterface::ONEY_3X_4X_LEGACY_PRODUCT_ID . '/';
    }

    private function getNewPathPrefix(): string
    {
        return MoveSettingsForPaymentProducts::GENERAL_RP_PATH
            . PaymentProductsDetailsInterface::ONEY_3X_4X_PRODUCT_ID . '/';
    }

    public static function getDependencies(): array
    {
        return [
            MoveSettingsForPaymentProducts::class,
            MoveActiveFieldOfPaymentProducts::class,
        ];
    }

    public function getAliases(): array
    {
        return [];
    }
}
