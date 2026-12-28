<?php
declare(strict_types=1);

namespace Worldline\RedirectPayment\Setup\Patch\Data;

use Magento\Framework\App\Cache\Manager;
use Magento\Framework\App\Cache\Type\Config as CacheTypeConfig;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Psr\Log\LoggerInterface;
use Worldline\PaymentCore\Api\Data\PaymentProductsDetailsInterface;

class MigrateChequeVacancesConnectTo5412 implements DataPatchInterface
{
    private $cacheManager;

    private $moduleDataSetup;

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

    public function apply(): MigrateChequeVacancesConnectTo5412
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

    private function copyRowsToNewProduct(array $legacyRows): bool
    {
        $existingKeys = [];
        foreach ($this->getRowsByPathPrefix($this->getNewPathPrefix()) as $row) {
            $existingKeys[$this->getRowKey($row)] = true;
        }

        $rowsToSave = [];
        foreach ($legacyRows as $row) {
            unset($row['config_id'], $row['updated_at']);
            $row['path'] = $this->getNewPathPrefix() . substr($row['path'], strlen($this->getLegacyPathPrefix()));
            if (isset($existingKeys[$this->getRowKey($row)])) {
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
                'Chèque-Vacances Connect settings were not copied from 5403 to 5412, 5403 stays enabled: '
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
            . PaymentProductsDetailsInterface::CHEQUE_VACANCES_CONNECT_LEGACY_PRODUCT_ID . '/';
    }

    private function getNewPathPrefix(): string
    {
        return MoveSettingsForPaymentProducts::GENERAL_RP_PATH
            . PaymentProductsDetailsInterface::CHEQUE_VACANCES_CONNECT_PRODUCT_ID . '/';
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
