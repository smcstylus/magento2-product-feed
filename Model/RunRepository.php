<?php
/**
 * SMCstylus_ProductFeed – Run log.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model;

use Magento\Framework\App\ResourceConnection;

class RunRepository
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function start(int $feedId): int
    {
        $db = $this->resource->getConnection();
        $db->insert($this->resource->getTableName('smcstylus_product_feed_run'), [
            'feed_id' => $feedId,
            'started_at' => gmdate('Y-m-d H:i:s'),
            'status' => 'running',
        ]);
        return (int)$db->lastInsertId();
    }

    /** @return int rows removed */
    public function purgeOlderThan(int $days): int
    {
        return (int)$this->resource->getConnection()->delete(
            $this->resource->getTableName('smcstylus_product_feed_run'),
            ['started_at < ?' => gmdate('Y-m-d H:i:s', time() - max(1, $days) * 86400)]
        );
    }

    public function finish(int $runId, RunResult $r, bool $published): void
    {
        $this->resource->getConnection()->update(
            $this->resource->getTableName('smcstylus_product_feed_run'),
            [
                'finished_at' => gmdate('Y-m-d H:i:s'),
                'status' => $r->status,
                'products' => $r->products,
                'skipped' => $r->skipped,
                'skipped_reasons' => json_encode($r->reasons),
                'message' => $r->message,
                'published' => (int)$published,
            ],
            ['run_id = ?' => $runId]
        );
    }
}
