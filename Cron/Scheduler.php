<?php
/**
 * SMCstylus_ProductFeed – Scheduler.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Cron;

use Magento\Framework\Lock\LockManagerInterface;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductFeed\Model\FeedRepository;
use SMCstylus\ProductFeed\Model\GeneratorFactory;
use SMCstylus\ProductFeed\Model\Incident\Notifier;
use SMCstylus\ProductFeed\Model\Incident\Repository as Incidents;
use SMCstylus\ProductFeed\Model\RequestQueue;
use SMCstylus\ProductFeed\Model\Schedule\Slots;
use SMCstylus\ProductFeed\Model\State\FeedState;

/**
 * Every minute: watch for late feeds, generate at most one feed (generate-now requests first, then
 * the oldest due slot), send the alerts. A module-level lock keeps overlapping cron runs apart.
 */
class Scheduler
{
    public const LOCK = 'smc_product_feed_scheduler';

    public function __construct(
        private readonly FeedRepository $feeds,
        private readonly Slots $slots,
        private readonly RequestQueue $queue,
        private readonly GeneratorFactory $generatorFactory,
        private readonly Incidents $incidents,
        private readonly Notifier $notifier,
        private readonly FeedState $state,
        private readonly LockManagerInterface $lockManager,
        private readonly LoggerManager $loggerManager
    ) {
    }

    /** Never throws: each step fails on its own and is logged. */
    public function execute(): void
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->guard(fn() => $this->watch($now));
        $this->guard(fn() => $this->run($now));
        $this->guard(fn() => $this->notifier->flush());
    }

    /**
     * Generates one feed, if any is waiting.
     *
     * @param int[]|null $only restrict to these feeds
     * @return int|null id of the feed that was generated
     */
    public function run(\DateTimeImmutable $now, ?array $only = null): ?int
    {
        if (!$this->lockManager->lock(self::LOCK, 0)) {
            return null;
        }
        try {
            $feedId = $this->queue->next($only);
            $requested = $feedId !== null;
            $feedId ??= $this->claimDue($now, $only);
            if ($feedId === null) {
                return null;
            }
            // a generate-now request that met a held feed lock is not lost
            if ($this->generate($feedId) === 'skipped' && $requested) {
                $this->queue->request($feedId, 'requeued');
            }
            return $feedId;
        } finally {
            $this->lockManager->unlock(self::LOCK);
        }
    }

    /**
     * Opens feed_stale for feeds that are read but late, resolves it for the others.
     *
     * @param int[]|null $only restrict to these feeds
     */
    public function watch(\DateTimeImmutable $now, ?array $only = null): void
    {
        foreach ($this->feeds->listAll() as $feed) {
            $id = (int)$feed->getId();
            if ($only !== null && !in_array($id, $only, true)) {
                continue;
            }
            try {
                $state = $feed->getIsActive() ? $this->state->forFeed($feed, $now->getTimestamp()) : 'ok';
                if ($state === 'stale') {
                    $this->incidents->open('feed_stale', $id, 'Last generated ' . $feed->getPublishedAt() . ' UTC.');
                } elseif ($state === 'ok' || $state === 'never') {
                    // error / unused keep it open: no recovery mail while the feed is still not healthy
                    $this->incidents->resolve('feed_stale', $id);
                }
            } catch (\Throwable $e) {
                $this->loggerManager->getForModule('SMCstylus_ProductFeed')->error('Stale check of feed ' . $id . ' failed: ' . $e->getMessage());
            }
        }
    }

    /** @param int[]|null $only */
    private function claimDue(\DateTimeImmutable $now, ?array $only): ?int
    {
        $due = [];
        foreach ($this->feeds->listAll() as $feed) {
            if (!$feed->getIsActive() || ($only !== null && !in_array((int)$feed->getId(), $only, true))) {
                continue;
            }
            if (($slot = $this->slots->due($feed, $now)) !== null) {
                $due[] = [$slot, $feed];
            }
        }
        usort($due, static fn($a, $b) => $a[0] <=> $b[0] ?: (int)$a[1]->getId() <=> (int)$b[1]->getId());
        foreach ($due as [$slot, $feed]) {
            // ponytail: a slot claimed here is spent even if the run is then skipped on a lost feed lock
            if ($this->slots->claim($feed, $slot)) {
                return (int)$feed->getId();
            }
        }
        return null;
    }

    private function generate(int $feedId): ?string
    {
        try {
            $result = $this->generatorFactory->create()->generate($feedId);
        } catch (\Throwable $e) {
            $this->loggerManager->getForModule('SMCstylus_ProductFeed')->error('Scheduled run of feed ' . $feedId . ' failed: ' . $e->getMessage());
            $this->incidents->open('feed_failed', $feedId, mb_substr($e->getMessage(), 0, 500));
            return null;
        }
        try {
            $this->incidents->recordRun($feedId, $result);
            $this->notifier->sendSuccess($this->feeds->get($feedId), $result);
        } catch (\Throwable $e) {
            $this->loggerManager->getForModule('SMCstylus_ProductFeed')->error('Result of feed ' . $feedId . ' not recorded: ' . $e->getMessage());
        }
        return $result->status;
    }

    private function guard(callable $step): void
    {
        try {
            $step();
        } catch (\Throwable $e) {
            $this->loggerManager->getForModule('SMCstylus_ProductFeed')->error('Scheduler step failed: ' . $e->getMessage());
        }
    }
}
