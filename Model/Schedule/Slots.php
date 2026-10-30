<?php
/**
 * SMCstylus_ProductFeed – Schedule slots.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Schedule;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use SMCstylus\ProductFeed\Model\Feed;

/**
 * schedule = {days: int[0..6] (0 = Sunday), times: "HH:MM"[]} in the store time zone.
 * A slot is due once: the latest one at or before now that is newer than last_slot_at.
 */
class Slots
{
    private const LOOKBACK_DAYS = 7;

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ResourceConnection $resource
    ) {
    }

    public function due(Feed $feed, \DateTimeImmutable $nowUtc): ?\DateTimeImmutable
    {
        if ($feed->getMode() !== 'auto') {
            return null;
        }
        $schedule = $feed->getSchedule();
        $days = array_filter((array)($schedule['days'] ?? []), static fn($d) => is_numeric($d) && $d >= 0 && $d <= 6);
        $times = array_filter((array)($schedule['times'] ?? []), static fn($t) => is_string($t) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t));
        if (!$days || !$times) {
            return null;
        }
        $local = $nowUtc->setTimezone($this->zone($feed));
        $latest = null;
        for ($back = 0; $back <= self::LOOKBACK_DAYS; $back++) {
            $day = $local->modify('-' . $back . ' day');
            if (!in_array((int)$day->format('w'), array_map('intval', $days), true)) {
                continue;
            }
            foreach ($times as $time) {
                [$h, $m] = explode(':', $time);
                $slot = $day->setTime((int)$h, (int)$m, 0);
                if ($slot <= $local && ($latest === null || $slot > $latest)) {
                    $latest = $slot;
                }
            }
        }
        if ($latest === null) {
            return null;
        }
        $latest = $latest->setTimezone(new \DateTimeZone('UTC'));
        $last = $feed->getLastSlotAt();
        return $last === null || $latest > new \DateTimeImmutable($last, new \DateTimeZone('UTC')) ? $latest : null;
    }

    /** Marks the slot as run before anything is generated; false when another run already took it. */
    public function claim(Feed $feed, \DateTimeImmutable $slot): bool
    {
        $value = $slot->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $won = $this->resource->getConnection()->update(
            $this->resource->getTableName('smcstylus_product_feed'),
            ['last_slot_at' => $value],
            ['feed_id = ?' => $feed->getId(), '(last_slot_at IS NULL OR last_slot_at < ?)' => $value]
        ) > 0;
        if ($won) {
            $feed->setData('last_slot_at', $value);
        }
        return $won;
    }

    private function zone(Feed $feed): \DateTimeZone
    {
        $store = $feed->getStoreId();
        $tz = $store > 0
            ? $this->scopeConfig->getValue('general/locale/timezone', 'store', $store)
            : $this->scopeConfig->getValue('general/locale/timezone');
        try {
            return new \DateTimeZone((string)$tz ?: 'UTC');
        } catch (\Exception $e) {
            return new \DateTimeZone('UTC');
        }
    }
}
