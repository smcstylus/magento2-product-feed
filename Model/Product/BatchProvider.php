<?php
/**
 * SMCstylus_ProductFeed – Product batches.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Product;

use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\ResourceConnection;
use SMCstylus\ProductFeed\Model\Calculated\Repository as Calculated;
use SMCstylus\ProductFeed\Model\Condition\ConditionApplierInterface;
use SMCstylus\ProductFeed\Model\Config;
use SMCstylus\ProductFeed\Model\Feed;
use SMCstylus\ProductFeed\Model\Field\Definition;

class BatchProvider
{
    /** Always loaded: price, url, image and status sources depend on them. */
    private const BASE_ATTRIBUTES = [
        'name', 'status', 'visibility', 'url_key', 'price', 'special_price', 'special_from_date',
        'special_to_date', 'tax_class_id', 'image', 'small_image', 'thumbnail',
    ];

    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly ConditionApplierInterface $applier,
        private readonly Config $config,
        private readonly StoreScope $scope,
        private readonly ResourceConnection $resource,
        private readonly EavConfig $eav,
        private readonly Calculated $calculated
    ) {
    }

    /**
     * Rows of the feed's store view in entity_id order, one array per batch.
     *
     * @param int[]|null $productIds
     * @param int|null $limit a preview: only the first $limit products, in one batch
     * @return \Generator<Row[]>
     */
    public function batches(Feed $feed, ?array $productIds = null, ?int $limit = null): \Generator
    {
        $storeId = $feed->getStoreId();
        $attributes = $this->attributes($feed);
        $size = $limit ?? $this->config->getBatchSize();
        $last = 0;
        while (true) {
            // emulation covers loading only, never the consumer's code between batches
            [$rows, $last, $loaded] = $this->scope->run(
                $storeId,
                fn() => $this->load($feed, $attributes, $productIds, $last, $size)
            );
            if ($rows) {
                yield $rows;
            }
            if ($loaded < $size || $limit !== null) {
                return;
            }
        }
    }

    /** @return string[] attribute codes the feed's fields read */
    private function attributes(Feed $feed): array
    {
        $codes = self::BASE_ATTRIBUTES;
        $calculated = [];
        $walk = function (array $defs) use (&$walk, &$codes, &$calculated): void {
            /** @var Definition $d */
            foreach ($defs as $d) {
                if ($d->source['kind'] === 'attribute' && $d->source['code'] !== '') {
                    // "a|b": the first non-empty of the attributes wins
                    array_push($codes, ...explode('|', $d->source['code']));
                }
                $d->source['kind'] === 'calculated' && $calculated[] = $d->source['code'];
                $walk($d->children);
            }
        };
        $walk($feed->getFields());
        // calculated fields evaluate on the loaded row, so what their conditions and values read must be loaded too
        array_push($codes, ...$this->calculated->usedAttributes($calculated));
        // post-filtered rules read these from the loaded product
        $rule = function (array $node) use (&$rule, &$codes): void {
            if (isset($node['attribute']) && is_string($node['attribute'])) {
                $codes[] = $node['attribute'];
            }
            foreach ((array)($node['conditions'] ?? []) as $child) {
                is_array($child) && $rule($child);
            }
        };
        $rule((array)($feed->getSettings('conditions')['rules'] ?? []));
        return array_values(array_filter(
            array_unique($codes),
            fn(string $c) => (int)$this->eav->getAttribute('catalog_product', $c)->getId() > 0
        ));
    }

    private function collection(int $storeId, array $attributes): Collection
    {
        $c = $this->collectionFactory->create();
        $c->setStoreId($storeId)->addAttributeToSelect($attributes)->setOrder('entity_id', 'ASC');
        return $c;
    }

    private function load(Feed $feed, array $attributes, ?array $productIds, int $last, int $size): array
    {
        $storeId = $feed->getStoreId();
        $c = $this->collection($storeId, $attributes);
        $c->addStoreFilter($storeId)->addFieldToFilter('entity_id', ['gt' => $last]);
        if ($productIds !== null) {
            $c->addFieldToFilter('entity_id', ['in' => $productIds ?: [0]]);
        }
        $c->setPageSize($size)->setCurPage(1);
        $this->applier->apply($c, $feed);
        $items = array_values($c->getItems());
        if (!$items) {
            return [[], $last, 0];
        }
        $ids = array_map(static fn($p) => (int)$p->getId(), $items);

        $parentOf = $this->parentIds($ids);
        $parents = [];
        if ($parentOf) {
            $pc = $this->collection($storeId, $attributes);
            $pc->addFieldToFilter('entity_id', ['in' => array_values(array_unique(array_merge(...array_values($parentOf))))]);
            foreach ($pc->getItems() as $p) {
                $parents[(int)$p->getId()] = $p;
            }
        }
        $all = $ids;
        $skus = array_map(static fn($p) => (string)$p->getSku(), $items);
        foreach ($parents as $pid => $p) {
            $all[] = $pid;
            $skus[] = (string)$p->getSku();
        }
        $batch = new Batch($storeId, array_values(array_unique($all)), array_values(array_unique($skus)));

        $enabledOnly = !empty($feed->getSettings('conditions')['quick']['enabled']);
        $parentRows = [];
        $rows = [];
        foreach ($items as $product) {
            $parent = null;
            // intended: with "exclude disabled" on, a disabled parent gives no parent values (the child's own are used, so
            // item_group_id stays empty); a disabled parent is not sold and Google must not group under it, as Amasty does
            $candidates = array_values(array_filter(
                $parentOf[(int)$product->getId()] ?? [],
                static fn(int $id) => isset($parents[$id]) && (!$enabledOnly || (int)$parents[$id]->getStatus() === 1)
            ));
            if ($candidates) {
                // prefer an enabled parent, else the first one
                $pick = $candidates[0];
                foreach ($candidates as $id) {
                    if ((int)$parents[$id]->getStatus() === 1) {
                        $pick = $id;
                        break;
                    }
                }
                $parent = $parentRows[$pick] ??= new Row($parents[$pick], null, $batch);
            }
            $rows[] = new Row($product, $parent, $batch);
        }
        return [$this->applier->postFilter($rows, $feed), end($ids), count($items)];
    }

    /**
     * Configurable, bundle and grouped parents of the given children.
     *
     * @param int[] $childIds
     * @return array<int, int[]> child id => parent ids
     */
    private function parentIds(array $childIds): array
    {
        $db = $this->resource->getConnection();
        $t = fn(string $n) => $this->resource->getTableName($n);
        $in = $db->quote($childIds);
        $rows = $db->fetchAll(
            "SELECT product_id AS child, parent_id AS parent FROM {$t('catalog_product_super_link')} WHERE product_id IN ($in)
             UNION SELECT product_id, parent_product_id FROM {$t('catalog_product_bundle_selection')} WHERE product_id IN ($in)
             UNION SELECT linked_product_id, product_id FROM {$t('catalog_product_link')}
               WHERE link_type_id = 3 AND linked_product_id IN ($in)"
        );
        $map = [];
        foreach ($rows as $r) {
            $map[(int)$r['child']][] = (int)$r['parent'];
        }
        return array_map(static fn(array $ids) => array_values(array_unique($ids)), $map);
    }
}
