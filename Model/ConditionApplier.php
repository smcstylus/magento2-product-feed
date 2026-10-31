<?php
/**
 * SMCstylus_ProductFeed – Product condition applier.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model;

use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\ProductFeed\Model\Condition\ConditionApplierInterface;
use SMCstylus\ProductFeed\Model\Condition\Sql;
use SMCstylus\ProductFeed\Model\Product\Row;
use SMCstylus\ProductFeed\Model\Rule\Condition\SqlAwareInterface;
use SMCstylus\ProductFeed\Model\Rule\RuleFactory;

/** Feed settings.conditions: quick filters and the rule tree as SQL; what SQL cannot say is validated per batch. */
class ConditionApplier implements ConditionApplierInterface
{
    public function __construct(
        private readonly RuleFactory $ruleFactory,
        private readonly Sql $sql,
        private readonly EavConfig $eav,
        private readonly CategoryMap $categoryMap
    ) {
    }

    public function apply(Collection $collection, Feed $feed): void
    {
        $storeId = $feed->getStoreId();
        $quick = (array)($feed->getSettings('conditions')['quick'] ?? []);
        if (!empty($quick['enabled'])) {
            $collection->addAttributeToFilter('status', 1);
        }
        if (!empty($quick['visible'])) {
            $collection->addAttributeToFilter('visibility', ['neq' => 1]);
        }
        $select = $collection->getSelect();
        if (!empty($quick['in_stock'])) {
            $select->where($this->sql->stock('stock_status', $storeId) . ' = 1');
        }
        if (!empty($quick['exclude_disabled_parent'])) {
            $statusId = (int)$this->eav->getAttribute('catalog_product', 'status')->getId();
            $select->where('NOT ' . $this->sql->hasDisabledParent(
                fn(string $parent) => $this->sql->eav('catalog_product_entity_int', $statusId, $storeId, $parent)
            ));
        }
        if (!empty($quick['exclude_categories'])) {
            $select->where('NOT ' . $this->sql->inCategories((array)$quick['exclude_categories']));
        }
        if (!empty($quick['skip_mapped_categories']) && ($skipped = $this->categoryMap->skippedIds($feed))) {
            $select->where('NOT ' . $this->sql->onlyIn($skipped));
        }
        $sql = $this->rule($feed)?->toSql($storeId);
        if ($sql !== null) {
            $select->where($sql);
        }
    }

    public function postFilter(array $rows, Feed $feed): array
    {
        $rule = $this->rule($feed);
        if (!$rule || $rule->toSql($feed->getStoreId()) !== null) {
            return $rows;
        }
        return array_values(array_filter($rows, static fn(Row $r) => (bool)$rule->validate($r->product)));
    }

    private function rule(Feed $feed): ?SqlAwareInterface
    {
        $tree = $feed->getSettings('conditions')['rules'] ?? null;
        if (!is_array($tree) || empty($tree['conditions'])) {
            return null;
        }
        $rule = $this->ruleFactory->create()->loadTree($tree);
        if ($rule->isInvalid()) {
            // fail safe: a feed with a damaged rule stops instead of exporting more than the rule meant
            throw new LocalizedException(__('A rule contains a condition this module does not know.'));
        }
        return $rule;
    }
}
