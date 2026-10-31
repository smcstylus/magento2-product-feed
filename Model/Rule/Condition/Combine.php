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
use SMCstylus\ProductFeed\Model\Calculated\Repository;

class Combine extends BaseCombine implements SqlAwareInterface
{
    /** The only classes a rule tree may instantiate, checked before the condition factory is called. */
    public const ALLOWED = [self::class, Product::class, Inventory::class];
    public const MAX_DEPTH = 5;

    /** A node of the loaded tree was refused (unknown class, too deep, malformed): the rule matches nothing. */
    private bool $invalid = false;

    public function __construct(
        Context $context,
        private readonly ProductFactory $productFactory,
        private readonly InventoryFactory $inventoryFactory,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /** Plain class name, never the generated "\Interceptor" subclass: the widget posts it back and NewConditionHtml compares it. */
    public function getType()
    {
        return self::class;
    }

    public function isInvalid(): bool
    {
        return $this->invalid;
    }

    /**
     * Like the parent, but every child type is checked against ALLOWED and MAX_DEPTH before anything is instantiated.
     * A refused child is logged and marks this tree invalid (it then matches nothing, never more). A nested combine
     * left without conditions is dropped: an empty group is "no rule", it must not widen an "any" group.
     */
    public function loadArray($arr, $key = 'conditions')
    {
        return $this->loadChecked((array)$arr, (string)$key, 0);
    }

    private function loadChecked(array $arr, string $key, int $depth): static
    {
        $this->setAggregator($arr['aggregator'] ?? $arr['attribute'] ?? null)->setValue($arr['value'] ?? $arr['operator'] ?? null);
        $this->invalid = false;
        $children = $arr[$key] ?? [];
        if (!is_array($children)) {
            $this->invalid = !empty($children);
            return $this;
        }
        foreach ($children as $child) {
            $type = is_array($child) && is_string($child['type'] ?? null) ? Repository::canonicalType($child['type']) : '';
            if (!in_array($type, self::ALLOWED, true) || ($type === self::class && $depth + 1 > self::MAX_DEPTH)) {
                $this->invalid = true;
                $this->_logger->critical('SMCstylus_ProductFeed: rule node refused (type "' . substr((string)preg_replace('/[^\w\\\\]/', '?', $type), 0, 120) . '", depth ' . ($depth + 1) . ').');
                continue;
            }
            $condition = $this->_conditionFactory->create($type);
            $this->addCondition($condition);
            if ($condition instanceof self) {
                $condition->loadChecked($child, $key, $depth + 1);
                $this->invalid = $this->invalid || $condition->invalid;
                if (!$condition->getConditions()) {
                    $list = $this->getConditions();
                    array_pop($list);
                    $this->setConditions($list);
                }
            } else {
                $condition->loadArray($child, $key);
            }
        }
        return $this;
    }

    public function validate(\Magento\Framework\Model\AbstractModel $model)
    {
        return !$this->invalid && parent::validate($model);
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
            ['value' => self::class, 'label' => __('Conditions Combination')],
            ['label' => __('Product Attribute'), 'value' => $attrs],
            ['label' => __('Inventory'), 'value' => $stock],
        ]);
    }

    public function toSql(int $storeId): ?string
    {
        if ($this->invalid) {
            return '0 = 1';
        }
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
