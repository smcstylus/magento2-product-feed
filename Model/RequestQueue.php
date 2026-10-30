<?php
/**
 * SMCstylus_ProductFeed – Generate-now requests.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model;

use Magento\Framework\App\ResourceConnection;

/** One pending "generate now" per feed; the scheduler takes them oldest first. */
class RequestQueue
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function request(int $feedId, string $user): void
    {
        $this->resource->getConnection()->insertOnDuplicate(
            $this->table(),
            ['feed_id' => $feedId, 'requested_at' => gmdate('Y-m-d H:i:s'), 'requested_by' => mb_substr($user, 0, 64)],
            ['requested_by']
        );
    }

    /**
     * Takes the oldest request: the delete is the claim, so two runs never get the same one.
     *
     * @param int[]|null $only restrict to these feeds
     */
    public function next(?array $only = null): ?int
    {
        $db = $this->resource->getConnection();
        $select = $db->select()->from($this->table(), 'feed_id')->order(['requested_at ASC', 'feed_id ASC']);
        if ($only !== null) {
            $select->where('feed_id IN (?)', $only ?: [0]);
        }
        foreach ($db->fetchCol($select) as $feedId) {
            if ($db->delete($this->table(), ['feed_id = ?' => (int)$feedId]) > 0) {
                return (int)$feedId;
            }
        }
        return null;
    }

    private function table(): string
    {
        return $this->resource->getTableName('smcstylus_product_feed_request');
    }
}
