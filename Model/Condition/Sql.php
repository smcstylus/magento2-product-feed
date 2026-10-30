<?php
/**
 * SMCstylus_ProductFeed – SQL fragments for conditions.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Condition;

use Magento\Framework\App\ResourceConnection;
use Magento\InventorySalesApi\Api\StockResolverInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Logger\LoggerManager;

/** Builds SQL expressions over the product collection's `e` alias; shared by quick filters and rule conditions. */
class Sql
{
    public const STATIC_COLUMNS = ['entity_id', 'attribute_set_id', 'type_id', 'sku', 'created_at', 'updated_at'];

    private array $stockIds = [];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly StoreManagerInterface $stores,
        private readonly StockResolverInterface $stockResolver,
        private readonly LoggerManager $loggerManager
    ) {
    }

    /** Store value with fallback to the default scope, for an EAV attribute stored in $table. */
    public function eav(string $table, int $attributeId, int $storeId, string $entity = 'e.entity_id'): string
    {
        $t = $this->resource->getTableName($table);
        $one = fn(int $s) => "(SELECT v.value FROM $t v WHERE v.entity_id = $entity AND v.attribute_id = $attributeId AND v.store_id = $s)";
        return $storeId > 0 ? "COALESCE({$one($storeId)}, {$one(0)})" : $one(0);
    }

    public function warn(string $message): void
    {
        $this->loggerManager->getForModule('SMCstylus_ProductFeed')->warning($message);
    }

    /** MSI stock of the store view's website. */
    private function stockId(int $storeId): int
    {
        return $this->stockIds[$storeId] ??= $this->resolveStock($storeId);
    }

    private function resolveStock(int $storeId): int
    {
        try {
            $code = $this->stores->getStore($storeId)->getWebsite()->getCode();
            return (int)$this->stockResolver->execute('website', $code)->getStockId();
        } catch (\Exception $e) {
            $this->warn('stock of store ' . $storeId . ' not resolved, default stock used: ' . $e->getMessage());
            return 1;
        }
    }

    /** qty, salable_qty (qty minus reservations) or stock_status of the product row `e` in the website stock. */
    public function stock(string $what, int $storeId): string
    {
        $id = $this->stockId($storeId);
        $index = $this->resource->getTableName('inventory_stock_' . $id);
        $col = $what === 'stock_status' ? 'is_salable' : 'quantity';
        $expr = "(SELECT i.$col FROM $index i WHERE i.sku = e.sku)";
        if ($what === 'salable_qty') {
            $res = $this->resource->getTableName('inventory_reservation');
            // ponytail: ignores the configured min_qty threshold; subtract it here if feeds ever need it
            $expr = "($expr + COALESCE((SELECT SUM(r.quantity) FROM $res r WHERE r.stock_id = $id AND r.sku = e.sku), 0))";
        }
        return $what === 'stock_status' ? "COALESCE($expr, 0)" : $expr;
    }

    /** Value of an expression for one product, for validating a single loaded product. */
    public function fetch(string $expr, int $productId)
    {
        $t = $this->resource->getTableName('catalog_product_entity');
        return $this->resource->getConnection()->fetchOne("SELECT $expr FROM $t e WHERE e.entity_id = ?", [$productId]);
    }

    /** Condition on categories assigned to the product, directly. */
    public function inCategories(array $ids): string
    {
        $t = $this->resource->getTableName('catalog_category_product');
        $in = $this->resource->getConnection()->quote(array_map('intval', $ids) ?: [0]);
        return "EXISTS (SELECT 1 FROM $t cp WHERE cp.product_id = e.entity_id AND cp.category_id IN ($in))";
    }

    /** In at least one of the categories and in no other. */
    public function onlyIn(array $ids): string
    {
        $t = $this->resource->getTableName('catalog_category_product');
        $in = $this->resource->getConnection()->quote(array_map('intval', $ids) ?: [0]);
        return '(' . $this->inCategories($ids) . " AND NOT EXISTS (SELECT 1 FROM $t o WHERE o.product_id = e.entity_id AND o.category_id NOT IN ($in)))";
    }

    /** Child of a parent with the given EAV expression for status, evaluated by $statusOf(parent column). */
    public function hasDisabledParent(callable $statusOf): string
    {
        $t = $this->resource->getTableName('catalog_product_relation');
        return "EXISTS (SELECT 1 FROM $t rel WHERE rel.child_id = e.entity_id AND {$statusOf('rel.parent_id')} = 2)";
    }
}
