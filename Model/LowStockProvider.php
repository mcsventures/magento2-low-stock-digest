<?php
declare(strict_types=1);

namespace Mconnect\LowStockDigest\Model;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\CatalogInventory\Api\StockConfigurationInterface;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\Module\Manager as ModuleManager;

/**
 * Reads the products below their Notify for Quantity Below threshold with plain SQL.
 *
 * Legacy rules follow Magento\Reports\Model\ResourceModel\Product\Lowstock\Collection:
 * qty < IF(use_config_notify_stock_qty = 1, config, notify_stock_qty), Manage Stock on, qty product types.
 * MSI rules follow Magento\InventoryLowQuantityNotification\Model\ResourceModel\LowQuantityCollection:
 * quantity < IFNULL(notify_stock_qty, config) per source item, enabled sources only.
 */
class LowStockProvider
{
    private const LEGACY_DEFAULT_STOCK_ID = 1;

    /** @var ResourceConnection */
    private $resource;

    /** @var StockConfigurationInterface */
    private $stockConfiguration;

    /** @var EavConfig */
    private $eavConfig;

    /** @var MetadataPool */
    private $metadataPool;

    /** @var ModuleManager */
    private $moduleManager;

    /** @var Config */
    private $config;

    /** @var string|null */
    private $mode;

    public function __construct(
        ResourceConnection $resource,
        StockConfigurationInterface $stockConfiguration,
        EavConfig $eavConfig,
        MetadataPool $metadataPool,
        ModuleManager $moduleManager,
        Config $config
    ) {
        $this->resource = $resource;
        $this->stockConfiguration = $stockConfiguration;
        $this->eavConfig = $eavConfig;
        $this->metadataPool = $metadataPool;
        $this->moduleManager = $moduleManager;
        $this->config = $config;
    }

    /**
     * Returns Config::MODE_LEGACY or Config::MODE_MSI.
     */
    public function getMode(): string
    {
        if ($this->mode === null) {
            $wanted = $this->config->getSourceMode();
            if ($wanted === Config::MODE_LEGACY) {
                $this->mode = Config::MODE_LEGACY;
            } else {
                $this->mode = $this->isMsiAvailable() ? Config::MODE_MSI : Config::MODE_LEGACY;
            }
        }
        return $this->mode;
    }

    /**
     * True when the setting asks for MSI but MSI tables are missing.
     */
    public function isMsiFallback(): bool
    {
        return $this->config->getSourceMode() === Config::MODE_MSI && $this->getMode() === Config::MODE_LEGACY;
    }

    public function getNotifyQtyDefault(): float
    {
        return (float)$this->stockConfiguration->getNotifyStockQty();
    }

    public function count(): int
    {
        $connection = $this->getConnection();
        $select = $connection->select()->from(['t' => $this->buildSelect()], ['cnt' => new \Zend_Db_Expr('COUNT(*)')]);
        return (int)$connection->fetchOne($select);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getItems(int $limit, int $offset = 0): array
    {
        $select = $this->buildSelect();
        $select->order(['qty ASC', 'sku ASC', 'source_code ASC']);
        $select->limit(max(1, $limit), max(0, $offset));
        $rows = [];
        foreach ($this->getConnection()->fetchAll($select) as $row) {
            $rows[] = [
                'product_id' => (int)$row['product_id'],
                'sku' => (string)$row['sku'],
                'name' => (string)$row['name'],
                'type_id' => (string)$row['type_id'],
                'source_code' => (string)$row['source_code'],
                'source_name' => (string)$row['source_name'],
                'qty' => (float)$row['qty'],
                'notify_qty' => (float)$row['notify_qty'],
                'is_in_stock' => (int)$row['is_in_stock'] === 1,
                'is_enabled' => (int)$row['product_status'] === Status::STATUS_ENABLED,
            ];
        }
        return $rows;
    }

    private function buildSelect(): Select
    {
        return $this->getMode() === Config::MODE_MSI ? $this->buildMsiSelect() : $this->buildLegacySelect();
    }

    private function buildLegacySelect(): Select
    {
        $connection = $this->getConnection();
        $threshold = $connection->getCheckSql(
            'si.use_config_notify_stock_qty = 1',
            $this->sqlNumber($this->getNotifyQtyDefault()),
            'si.notify_stock_qty'
        );
        $manageStock = $connection->getCheckSql(
            'si.use_config_manage_stock = 1',
            (string)(int)$this->stockConfiguration->getManageStock(),
            'si.manage_stock'
        );

        $select = $connection->select()
            ->from(['si' => $this->resource->getTableName('cataloginventory_stock_item')], [])
            ->join(['e' => $this->resource->getTableName('catalog_product_entity')], 'e.entity_id = si.product_id', [])
            ->columns([
                'product_id' => 'e.entity_id',
                'sku' => 'e.sku',
                'type_id' => 'e.type_id',
                'source_code' => new \Zend_Db_Expr("''"),
                'source_name' => new \Zend_Db_Expr("''"),
                'qty' => 'si.qty',
                'notify_qty' => $threshold,
                'is_in_stock' => 'si.is_in_stock',
            ])
            ->where('si.qty < ' . $threshold)
            ->where($manageStock . ' = 1');

        if ($this->config->onlyInStock()) {
            $select->where('si.is_in_stock = 1');
        }
        $this->addProductConditions($select);
        return $select;
    }

    private function buildMsiSelect(): Select
    {
        $connection = $this->getConnection();
        $default = $this->sqlNumber($this->getNotifyQtyDefault());
        $manageDefault = (string)(int)$this->stockConfiguration->getManageStock();

        $select = $connection->select()
            ->from(['isi' => $this->resource->getTableName('inventory_source_item')], [])
            ->join(
                ['src' => $this->resource->getTableName('inventory_source')],
                'src.source_code = isi.source_code AND src.enabled = 1',
                []
            )
            ->join(['e' => $this->resource->getTableName('catalog_product_entity')], 'e.sku = isi.sku', [])
            ->joinLeft(
                ['si' => $this->resource->getTableName('cataloginventory_stock_item')],
                'si.product_id = e.entity_id AND si.stock_id = ' . self::LEGACY_DEFAULT_STOCK_ID
                . ' AND si.website_id = ' . (int)$this->stockConfiguration->getDefaultScopeId(),
                []
            );

        $threshold = new \Zend_Db_Expr($default);
        if ($this->isNotificationConfigAvailable()) {
            $select->joinLeft(
                ['cfg' => $this->resource->getTableName('inventory_low_stock_notification_configuration')],
                'cfg.source_code = isi.source_code AND cfg.sku = isi.sku',
                []
            );
            $threshold = $connection->getIfNullSql('cfg.notify_stock_qty', $default);
        }
        $manageStock = $connection->getIfNullSql(
            (string)$connection->getCheckSql('si.use_config_manage_stock = 1', $manageDefault, 'si.manage_stock'),
            $manageDefault
        );

        $select->columns([
            'product_id' => 'e.entity_id',
            'sku' => 'e.sku',
            'type_id' => 'e.type_id',
            'source_code' => 'isi.source_code',
            'source_name' => 'src.name',
            'qty' => 'isi.quantity',
            'notify_qty' => $threshold,
            'is_in_stock' => 'isi.status',
        ])
            ->where('isi.quantity < ' . $threshold)
            ->where($manageStock . ' = 1');

        if ($this->config->onlyInStock()) {
            $select->where('isi.status = 1');
        }
        $this->addProductConditions($select);
        return $select;
    }

    private function addProductConditions(Select $select): void
    {
        $connection = $this->getConnection();
        $linkField = $this->metadataPool->getMetadata(ProductInterface::class)->getLinkField();
        $nameId = (int)$this->eavConfig->getAttribute(Product::ENTITY, 'name')->getAttributeId();
        $statusId = (int)$this->eavConfig->getAttribute(Product::ENTITY, 'status')->getAttributeId();

        $select->joinLeft(
            ['pname' => $this->resource->getTableName('catalog_product_entity_varchar')],
            sprintf('pname.%1$s = e.%1$s AND pname.store_id = 0 AND pname.attribute_id = %2$d', $linkField, $nameId),
            ['name' => 'pname.value']
        );
        $select->joinLeft(
            ['pstatus' => $this->resource->getTableName('catalog_product_entity_int')],
            sprintf('pstatus.%1$s = e.%1$s AND pstatus.store_id = 0 AND pstatus.attribute_id = %2$d', $linkField, $statusId),
            ['product_status' => 'pstatus.value']
        );
        if (!$this->config->includeDisabled()) {
            $select->where('pstatus.value = ?', Status::STATUS_ENABLED);
        }

        $types = array_keys(array_filter($this->stockConfiguration->getIsQtyTypeIds()));
        if ($types) {
            $select->where('e.type_id IN (?)', $types);
        }

        // Adobe Commerce content staging keeps several rows per product; use the one active now.
        $entityTable = $this->resource->getTableName('catalog_product_entity');
        if ($connection->tableColumnExists($entityTable, 'created_in')
            && $connection->tableColumnExists($entityTable, 'updated_in')
        ) {
            $now = time();
            $select->where('e.created_in <= ?', $now)->where('e.updated_in > ?', $now);
        }
    }

    private function isMsiAvailable(): bool
    {
        return $this->moduleManager->isEnabled('Magento_Inventory')
            && $this->getConnection()->isTableExists($this->resource->getTableName('inventory_source_item'))
            && $this->getConnection()->isTableExists($this->resource->getTableName('inventory_source'));
    }

    private function isNotificationConfigAvailable(): bool
    {
        return $this->moduleManager->isEnabled('Magento_InventoryLowQuantityNotification')
            && $this->getConnection()->isTableExists(
                $this->resource->getTableName('inventory_low_stock_notification_configuration')
            );
    }

    private function sqlNumber(float $value): string
    {
        return number_format($value, 4, '.', '');
    }

    private function getConnection(): AdapterInterface
    {
        return $this->resource->getConnection();
    }
}
