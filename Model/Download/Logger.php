<?php
/**
 * SMCstylus_ProductFeed – Download log.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Download;

use Magento\Framework\App\ResourceConnection;

class Logger
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function log(int $feedId, string $agentClass, string $userAgent, int $status): void
    {
        $this->resource->getConnection()->insert($this->resource->getTableName('smcstylus_product_feed_download'), [
            'feed_id' => $feedId,
            'at' => gmdate('Y-m-d H:i:s'),
            'agent_class' => $agentClass,
            'user_agent' => mb_substr($userAgent, 0, 255),
            'http_status' => $status,
        ]);
    }

    /** @return int rows removed */
    public function purgeOlderThan(int $days): int
    {
        return (int)$this->resource->getConnection()->delete(
            $this->resource->getTableName('smcstylus_product_feed_download'),
            ['at < ?' => gmdate('Y-m-d H:i:s', time() - max(1, $days) * 86400)]
        );
    }
}
