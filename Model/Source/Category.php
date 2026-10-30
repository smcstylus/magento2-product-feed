<?php
/**
 * SMCstylus_ProductFeed – Category sources.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Source;

use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\ProductFeed\Model\Feed;
use SMCstylus\ProductFeed\Model\Product\Row;

class Category
{
    public const CODES = ['category_path', 'category_deepest', 'category_mapped'];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function value(Row $row, string $code, Feed $feed): string
    {
        $deepest = $this->deepest($row);
        if ($deepest === 0) {
            return '';
        }
        $tree = $this->tree($row);
        $names = static function (int $id) use ($tree): array {
            $out = [];
            foreach ($tree['cats'][$id]['ids'] ?? [] as $cid) {
                if (($tree['cats'][$cid]['level'] ?? 0) >= 2) {
                    $out[] = $tree['cats'][$cid]['name'];
                }
            }
            return $out;
        };
        $path = implode(' > ', $names($deepest));
        return match ($code) {
            'category_path' => $path,
            'category_deepest' => (string)$tree['cats'][$deepest]['name'],
            'category_mapped' => $this->mapped($row, $feed, $tree, $deepest) ?? $path,
            default => '',
        };
    }

    /** Id of the deepest category of the row's product in the store's tree, 0 if none. */
    public function deepest(Row $row): int
    {
        $tree = $this->tree($row);
        $best = 0;
        foreach ($tree['products'][$row->id()] ?? [] as $cid) {
            $level = $tree['cats'][$cid]['level'] ?? 0;
            if ($level > ($tree['cats'][$best]['level'] ?? -1)) {
                $best = $cid;
            }
        }
        return $best;
    }

    /** Taxonomy path (or id) the map gives the category or its nearest mapped ancestor; feed rows beat global ones. */
    private function mapped(Row $row, Feed $feed, array $tree, int $deepest): ?string
    {
        $map = $row->batch->memo('catmap:' . (int)$feed->getId(), function () use ($feed) {
            $db = $this->resource->getConnection();
            $rows = $db->fetchAll(
                'SELECT * FROM ' . $this->resource->getTableName('smcstylus_product_feed_category_map')
                . ' WHERE feed_id IS NULL OR feed_id = ? ORDER BY feed_id IS NOT NULL',
                [(int)$feed->getId()]
            );
            $out = [];
            foreach ($rows as $r) {
                $out[(int)$r['category_id']] = $r;
            }
            return $out;
        });
        foreach (array_reverse($tree['cats'][$deepest]['ids']) as $cid) {
            $hit = $map[$cid] ?? null;
            if ($hit && ((string)$hit['target_path'] !== '' || (string)$hit['target_id'] !== '')) {
                return (string)$hit['target_path'] !== '' ? (string)$hit['target_path'] : (string)$hit['target_id'];
            }
        }
        return null;
    }

    /**
     * The store's category tree (name, level, ancestor ids) and the categories of this batch's products.
     *
     * @return array{cats: array, products: array<int, int[]>}
     */
    private function tree(Row $row): array
    {
        return $row->batch->memo('categories', function () use ($row) {
            $db = $this->resource->getConnection();
            $t = fn(string $n) => $this->resource->getTableName($n);
            $storeId = $row->batch->storeId;
            $root = (int)$this->storeManager->getStore($storeId)->getGroup()->getRootCategoryId();
            $cats = [];
            foreach ($db->fetchAll(
                "SELECT entity_id, path, level FROM {$t('catalog_category_entity')} WHERE path LIKE ? OR entity_id = ?",
                ["1/$root/%", $root]
            ) as $c) {
                $cats[(int)$c['entity_id']] = [
                    'level' => (int)$c['level'],
                    'ids' => array_map('intval', explode('/', $c['path'])),
                    'name' => '',
                ];
            }
            $nameAttr = (int)$db->fetchOne(
                "SELECT attribute_id FROM {$t('eav_attribute')} WHERE attribute_code = 'name'
                 AND entity_type_id = (SELECT entity_type_id FROM {$t('eav_entity_type')} WHERE entity_type_code = 'catalog_category')"
            );
            $names = $db->fetchAll(
                "SELECT entity_id, store_id, value FROM {$t('catalog_category_entity_varchar')}
                 WHERE attribute_id = ? AND store_id IN (0, ?) AND entity_id IN ({$db->quote(array_keys($cats) ?: [0])})",
                [$nameAttr, $storeId]
            );
            usort($names, static fn($a, $b) => (int)$a['store_id'] <=> (int)$b['store_id']);
            foreach ($names as $n) {
                $cats[(int)$n['entity_id']]['name'] = (string)$n['value'];
            }
            $products = [];
            foreach ($db->fetchAll(
                "SELECT product_id, category_id FROM {$t('catalog_category_product')} WHERE product_id IN ({$db->quote($row->batch->ids)}) ORDER BY category_id"
            ) as $r) {
                if (isset($cats[(int)$r['category_id']])) {
                    $products[(int)$r['product_id']][] = (int)$r['category_id'];
                }
            }
            return ['cats' => $cats, 'products' => $products];
        });
    }
}
