<?php
/**
 * SMCstylus_ProductFeed – Stock sources (MSI).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Source;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\InventorySalesApi\Api\AreProductsSalableInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Api\StockResolverInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\ProductFeed\Model\Product\Row;

/**
 * Stock of the sales channel (website) of the feed's store. Salable status and quantities are read once
 * per batch; salable_qty = indexed qty + reservations - min qty, as MSI's GetProductSalableQty.
 */
class Stock
{
    public const CODES = ['stock_status', 'qty', 'salable_qty'];

    /** Types without source items: MSI gives them no quantity. */
    private const NO_QTY_TYPES = ['configurable', 'bundle', 'grouped'];

    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly StockResolverInterface $stockResolver,
        private readonly AreProductsSalableInterface $areSalable,
        private readonly ResourceConnection $resource,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function value(Row $row, string $code): string
    {
        $sku = (string)$row->product->getSku();
        $stockId = $row->batch->memo('stock_id', fn() => (int)$this->stockResolver->execute(
            SalesChannelInterface::TYPE_WEBSITE,
            $this->storeManager->getStore($row->batch->storeId)->getWebsite()->getCode()
        )->getStockId());
        if ($code === 'stock_status') {
            $salable = $row->batch->memo('salable', function () use ($row, $stockId) {
                $map = [];
                foreach ($this->areSalable->execute($row->batch->skus, $stockId) as $result) {
                    $map[$result->getSku()] = $result->isSalable();
                }
                return $map;
            });
            return !empty($salable[$sku]) ? '1' : '0';
        }
        $level = in_array($row->product->getTypeId(), self::NO_QTY_TYPES, true)
            ? null
            : ($this->levels($row, $stockId)[$sku] ?? null);
        return $level === null ? '' : $this->number($code === 'qty' ? $level['qty'] : $level['salable']);
    }

    /** @return array<string, array{qty: float, salable: float}> sku => levels, one set of queries per batch */
    private function levels(Row $row, int $stockId): array
    {
        return $row->batch->memo('levels', function () use ($row, $stockId) {
            $db = $this->resource->getConnection();
            $t = fn(string $n) => $this->resource->getTableName($n);
            $skus = $db->quote($row->batch->skus);
            $index = [];
            if ($db->isTableExists($t('inventory_stock_' . $stockId))) {
                foreach ($db->fetchAll("SELECT sku, quantity, is_salable FROM {$t('inventory_stock_' . $stockId)} WHERE sku IN ($skus)") as $r) {
                    $index[$r['sku']] = [(float)$r['quantity'], (bool)$r['is_salable']];
                }
            }
            $reserved = $db->fetchPairs(
                "SELECT sku, SUM(quantity) FROM {$t('inventory_reservation')} WHERE stock_id = ? AND sku IN ($skus) GROUP BY sku",
                [$stockId]
            );
            $defaultMin = (float)$this->scopeConfig->getValue('cataloginventory/item_options/min_qty');
            $minQty = [];
            foreach ($db->fetchAll(
                "SELECT e.sku, i.min_qty, i.use_config_min_qty FROM {$t('cataloginventory_stock_item')} i
                 JOIN {$t('catalog_product_entity')} e ON e.entity_id = i.product_id WHERE e.sku IN ($skus)"
            ) as $r) {
                $minQty[$r['sku']] = (int)$r['use_config_min_qty'] ? $defaultMin : (float)$r['min_qty'];
            }
            $out = [];
            foreach ($index as $sku => [$qty, $salable]) {
                $out[$sku] = [
                    'qty' => $qty,
                    'salable' => $salable ? $qty + (float)($reserved[$sku] ?? 0) - ($minQty[$sku] ?? $defaultMin) : 0.0,
                ];
            }
            return $out;
        });
    }

    private function number(float $v): string
    {
        return rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.');
    }
}
