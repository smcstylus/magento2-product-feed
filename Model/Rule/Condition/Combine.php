<?php
/**
 * SMCstylus_ProductFeed – Rule combination.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Rule\Condition;

use Magento\Rule\Model\Condition\Combine as BaseCombine;
use Magento\Rule\Model\Condition\Context;

class Combine extends BaseCombine implements SqlAwareInterface
{
    public function __construct(
        Context $context,
        private readonly ProductFactory $productFactory,
        private readonly InventoryFactory $inventoryFactory,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getType()
    {
        return static::class;
    }

    public function getNewChildSelectOptions()
    {
        $product = $this->productFactory->create();
        $attrs = [];
        foreach ($product->loadAttributeOptions()->getAttributeOption() as $code => $label) {
            $attrs[] = ['value' => Product::class . '|' . $code, 'label' => $label];
        }
        $stock = [];
        foreach ($this->inventoryFactory->create()->loadAttributeOptions()->getAttributeOption() as $code => $label) {
            $stock[] = ['value' => Inventory::class . '|' . $code, 'label' => $label];
        }
        return array_merge_recursive(parent::getNewChildSelectOptions(), [
            ['value' => static::class, 'label' => __('Conditions Combination')],
            ['label' => __('Product Attribute'), 'value' => $attrs],
            ['label' => __('Inventory'), 'value' => $stock],
        ]);
    }

    public function toSql(int $storeId): ?string
    {
        $parts = [];
        foreach ($this->getConditions() as $child) {
            $sql = $child instanceof SqlAwareInterface ? $child->toSql($storeId) : null;
            if ($sql === null) {
                // ponytail: one non-SQL child sends the whole combine to the per-batch validate(); partial narrowing later if slow
                return null;
            }
            $parts[] = "($sql)";
        }
        if (!$parts) {
            return '1 = 1';
        }
        $sql = '(' . implode($this->getAggregator() === 'any' ? ' OR ' : ' AND ', $parts) . ')';
        return (int)$this->getValue() === 1 ? $sql : "NOT $sql";
    }
}
