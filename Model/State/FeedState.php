<?php
/**
 * SMCstylus_ProductFeed – Feed state.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\State;

use Magento\Framework\App\ResourceConnection;
use SMCstylus\ProductFeed\Model\Config;
use SMCstylus\ProductFeed\Model\Feed;

/** error > stale > unused > never > ok (spec 12.6); the same rule for manual and auto feeds. */
class FeedState
{
    public function __construct(
        private readonly Config $config,
        private readonly ResourceConnection $resource
    ) {
    }

    /** The state from the download log (a read is any answer below 400). */
    public function forFeed(Feed $feed, ?int $now = null): string
    {
        $db = $this->resource->getConnection();
        $last = $db->fetchOne(
            $db->select()->from($this->resource->getTableName('smcstylus_product_feed_download'), 'MAX(at)')
                ->where('feed_id = ?', $feed->getId())->where('http_status < ?', 400)
        );
        return $this->of($feed, $last ? [(string)$last] : [], $now);
    }

    /** @param string[] $downloads UTC "Y-m-d H:i:s" times of reads */
    public function of(Feed $feed, array $downloads, ?int $now = null): string
    {
        $now ??= time();
        $day = 86400;
        if ($feed->getStatus() === 'error') {
            return 'error';
        }
        $read = $downloads ? max(array_map(static fn($d) => strtotime($d . ' UTC'), $downloads)) : null;
        $published = $feed->getPublishedAt() ? strtotime($feed->getPublishedAt() . ' UTC') : null;
        if ($published !== null && $read !== null && $read >= $now - $this->config->getUsedWindowDays() * $day
            && $published < $now - $this->config->getStaleDays() * $day && $published < $read) {
            return 'stale';
        }
        $born = array_filter([
            $feed->getData('created_at') ? strtotime((string)$feed->getData('created_at') . ' UTC') : null,
            $published,
        ]);
        if (($read === null || $read < $now - $this->config->getUnusedDays() * $day)
            && $born && min($born) < $now - $this->config->getUnusedDays() * $day) {
            return 'unused';
        }
        return $published === null ? 'never' : 'ok';
    }
}
