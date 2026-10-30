<?php
/**
 * SMCstylus_ProductFeed – Amasty profile reader (read only).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Import\Amasty;

use Magento\Framework\App\ResourceConnection;

/** SELECTs on the Amasty Feed tables. Nothing here ever writes to them. */
class Reader
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function isAvailable(): bool
    {
        return $this->resource->getConnection()->isTableExists($this->resource->getTableName('amasty_feed_entity'));
    }

    /** @return array[] all columns, by entity_id */
    public function profiles(): array
    {
        return $this->all('amasty_feed_entity', 'entity_id');
    }

    /** @return array[] cron_day / cron_time rows of one profile */
    public function schedule(int $feedId): array
    {
        return $this->rows('amasty_feed_schedule', 'feed_id = ?', [$feedId], 'id');
    }

    /** @return array[] category mapping sets (code, name, taxonomy), by feed_category_id */
    public function categorySets(): array
    {
        return $this->all('amasty_feed_category', 'feed_category_id');
    }

    /** @return array[] rows of one mapping set */
    public function categoryMappings(int $setId): array
    {
        return $this->rows('amasty_feed_category_mapping', 'feed_category_id = ?', [$setId], 'entity_id');
    }

    public function calculatedFieldCount(): int
    {
        $db = $this->resource->getConnection();
        $t = $this->resource->getTableName('amasty_feed_field');
        return $db->isTableExists($t) ? (int)$db->fetchOne("SELECT COUNT(*) FROM $t") : 0;
    }

    /** @return array<int, array{code: string, name: string, conditions: array[]}> custom fields with their condition rows in Amasty's order */
    public function calculatedFields(): array
    {
        $out = [];
        foreach ($this->rows('amasty_feed_field', '1 = 1', [], 'feed_field_id') as $f) {
            $out[] = ['code' => (string)$f['code'], 'name' => (string)$f['name'],
                'conditions' => $this->rows('amasty_feed_field_conditions', 'feed_field_id = ?', [(int)$f['feed_field_id']], 'entity_id')];
        }
        return $out;
    }

    private function all(string $table, string $key): array
    {
        $out = [];
        foreach ($this->rows($table, '1 = 1', [], $key) as $r) {
            $out[(int)$r[$key]] = $r;
        }
        return $out;
    }

    private function rows(string $table, string $where, array $bind, string $order): array
    {
        $db = $this->resource->getConnection();
        $t = $this->resource->getTableName($table);
        return $db->isTableExists($t) ? $db->fetchAll("SELECT * FROM $t WHERE $where ORDER BY $order", $bind) : [];
    }
}
