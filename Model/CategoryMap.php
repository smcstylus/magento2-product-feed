<?php
/**
 * SMCstylus_ProductFeed – Category mapping.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model;

use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\ProductFeed\Model\Taxonomy\Index;

/** Category mapping rows (feed_id NULL = all feeds): read for the page, saved row by row, skip resolution for the feeds. */
class CategoryMap
{
    private const TABLE = 'smcstylus_product_feed_category_map';

    /** @var int[] category ids the last save() refused */
    private array $ignored = [];
    /** @var array<int, int[]> skippedIds() per feed id, dropped by save() */
    private array $skipped = [];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly CollectionFactory $categories,
        private readonly StoreManagerInterface $storeManager,
        private readonly Index $taxonomy
    ) {
    }

    /**
     * The store's categories in tree order (root category left out).
     *
     * @return array<int, array{name: string, level: int, ids: int[]}>
     */
    public function categories(int $storeId): array
    {
        $root = (int)$this->storeManager->getStore($storeId)->getGroup()->getRootCategoryId();
        $items = $this->categories->create()->setStoreId($storeId)->addAttributeToSelect('name')
            ->addFieldToFilter('path', ['like' => "1/$root/%"])->getItems();
        $out = [];
        foreach ($items as $c) {
            $out[(int)$c->getId()] = ['name' => (string)$c->getName(), 'level' => (int)$c->getLevel(),
                'ids' => array_map('intval', explode('/', (string)$c->getPath()))];
        }
        uasort($out, static fn($a, $b) => $a['ids'] <=> $b['ids']);
        return $out;
    }

    /** @return array<int, array> category id => row, of this feed only (null: the global rows) */
    public function forFeed(?int $feedId): array
    {
        $db = $this->resource->getConnection();
        $select = $db->select()->from($this->resource->getTableName(self::TABLE));
        $feedId === null ? $select->where('feed_id IS NULL') : $select->where('feed_id = ?', $feedId);
        $out = [];
        foreach ($db->fetchAll($select) as $r) {
            $out[(int)$r['category_id']] = $r;
        }
        return $out;
    }

    /**
     * Writes the given changes only; unchanged rows are not touched, an emptied row is deleted.
     *
     * @param array<int, array{path: string, id: string, skip: bool}> $changes category id => values
     * Only categories under the store's root are accepted; the others are listed by ignored().
     *
     * @return int rows written or deleted
     */
    public function save(?int $feedId, array $changes, string $locale, int $storeId): int
    {
        $this->skipped = [];
        $this->ignored = [];
        $root = (int)$this->storeManager->getStore($storeId)->getGroup()->getRootCategoryId();
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $existing = $this->forFeed($feedId);
        $valid = array_map('intval', $db->fetchCol(
            'SELECT entity_id FROM ' . $this->resource->getTableName('catalog_category_entity') . ' WHERE path LIKE ' . $db->quote("1/$root/%") . ' AND entity_id IN (' . $db->quote(array_map('intval', array_keys($changes)) ?: [0]) . ')'
        ));
        $n = 0;
        foreach ($changes as $cid => $v) {
            $cid = (int)$cid;
            if (!in_array($cid, $valid, true)) {
                $this->ignored[] = $cid;
                continue;
            }
            $id = trim((string)($v['id'] ?? ''));
            $id = ctype_digit($id) ? $id : '';
            $path = trim((string)($v['path'] ?? ''));
            if ($id !== '' && ($official = $this->taxonomy->byId($locale, (int)$id)) !== null) {
                $path = $official;
            }
            $row = ['target_path' => mb_substr($path, 0, 512), 'target_id' => $id !== '' ? $id : null, 'skip' => !empty($v['skip']) ? 1 : 0];
            $old = $existing[$cid] ?? null;
            if ($row['target_path'] === '' && $row['target_id'] === null && !$row['skip']) {
                $old && $n += $db->delete($table, ['map_id = ?' => (int)$old['map_id']]);
                continue;
            }
            if ($old === null) {
                $db->insert($table, ['feed_id' => $feedId, 'category_id' => $cid] + $row);
            } elseif ((string)$old['target_path'] !== $row['target_path'] || $old['target_id'] !== $row['target_id'] || (int)$old['skip'] !== $row['skip']) {
                $db->update($table, $row, ['map_id = ?' => (int)$old['map_id']]);
            } else {
                continue;
            }
            $n++;
        }
        return $n;
    }

    /** @return int[] */
    public function ignored(): array
    {
        return $this->ignored;
    }

    /**
     * Categories of the feed's store whose products the feed leaves out: the nearest row (the feed's own,
     * else the global one) on the category or an ancestor decides.
     *
     * @return int[]
     */
    public function skippedIds(Feed $feed): array
    {
        return $this->skipped[(int)$feed->getId() . ':' . $feed->getStoreId()] ??= $this->resolveSkipped($feed);
    }

    private function resolveSkipped(Feed $feed): array
    {
        $rows = $this->forFeed(null);
        $feedId = (int)$feed->getId();
        $feedId > 0 && $rows = $this->forFeed($feedId) + $rows;
        if (!array_filter($rows, static fn($r) => (int)$r['skip'])) {
            return [];
        }
        $out = [];
        foreach ($this->categories($feed->getStoreId()) as $cid => $c) {
            foreach (array_reverse($c['ids']) as $id) {
                if (isset($rows[$id])) {
                    (int)$rows[$id]['skip'] && $out[] = $cid;
                    break;
                }
            }
        }
        return $out;
    }
}
