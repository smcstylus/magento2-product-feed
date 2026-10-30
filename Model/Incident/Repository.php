<?php
/**
 * SMCstylus_ProductFeed – Incident storage.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Incident;

use Magento\Framework\App\ResourceConnection;
use SMCstylus\ProductFeed\Model\RunResult;

/**
 * notified_at is "the owner knows the current state": set after the alert, cleared when an alerted
 * incident resolves (the recovery mail is then due), set at once when one resolves unalerted.
 */
class Repository
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * Opens an incident unless one is already open for (type, feed), then only refreshes it.
     *
     * @return array{id: int, new: bool}
     */
    public function open(string $type, int $feedId, string $details): array
    {
        $db = $this->resource->getConnection();
        // a feed deleted while its run was going gets no incident (the key would refuse it anyway)
        if (!$db->fetchOne($db->select()->from($this->resource->getTableName('smcstylus_product_feed'), 'feed_id')->where('feed_id = ?', $feedId))) {
            return ['id' => 0, 'new' => false];
        }
        $now = gmdate('Y-m-d H:i:s');
        $details = mb_substr($details, 0, 2000);
        $id = $this->findOpen($type, $feedId);
        if ($id !== null) {
            $db->update($this->table(), ['last_seen_at' => $now, 'details' => $details], ['incident_id = ?' => $id]);
            return ['id' => $id, 'new' => false];
        }
        $db->insert($this->table(), [
            'type' => $type, 'feed_id' => $feedId, 'opened_at' => $now, 'last_seen_at' => $now, 'details' => $details,
        ]);
        return ['id' => (int)$db->lastInsertId($this->table()), 'new' => true];
    }

    /** @return int|null id of the incident that was open */
    public function resolve(string $type, int $feedId): ?int
    {
        $id = $this->findOpen($type, $feedId);
        if ($id === null) {
            return null;
        }
        $db = $this->resource->getConnection();
        $now = gmdate('Y-m-d H:i:s');
        $db->update($this->table(), [
            'resolved_at' => $now,
            'notified_at' => new \Zend_Db_Expr('IF(notified_at IS NULL, ' . $db->quote($now) . ', NULL)'),
        ], ['incident_id = ?' => $id]);
        return $id;
    }

    /** What a finished run means for the incidents of its feed. */
    public function recordRun(int $feedId, RunResult $r): void
    {
        if ($r->status === 'failed') {
            $this->open('feed_failed', $feedId, $r->message);
        } elseif ($r->status === 'blocked') {
            $this->open('feed_blocked', $feedId, $r->message);
        } elseif ($r->status === 'published') {
            $this->resolve('feed_failed', $feedId);
            $this->resolve('feed_blocked', $feedId);
            $r->uploadError !== null
                ? $this->open('feed_upload_failed', $feedId, $r->uploadError)
                : $this->resolve('feed_upload_failed', $feedId);
        }
    }

    /**
     * Open incidents never alerted, and resolved ones whose recovery mail is due.
     *
     * @param int[]|null $feedIds restrict to these feeds
     * @return array<int, array<string, mixed>>
     */
    public function unnotified(?array $feedIds = null): array
    {
        $db = $this->resource->getConnection();
        $select = $db->select()->from($this->table())->where('notified_at IS NULL')->order('incident_id ASC');
        if ($feedIds !== null) {
            $select->where('feed_id IN (?)', $feedIds ?: [0]);
        }
        return $db->fetchAll($select);
    }

    /** Claims the mail for this incident: true for exactly one caller until released. */
    public function markNotified(int $id): bool
    {
        return $this->resource->getConnection()->update(
            $this->table(),
            ['notified_at' => gmdate('Y-m-d H:i:s')],
            ['incident_id = ?' => $id, 'notified_at IS NULL']
        ) > 0;
    }

    /** Gives a claim back after a failed send, so the next run retries. */
    public function releaseNotified(int $id): void
    {
        $this->resource->getConnection()->update($this->table(), ['notified_at' => null], ['incident_id = ?' => $id]);
    }

    /** @return int rows removed */
    public function purgeResolvedOlderThan(int $days): int
    {
        return (int)$this->resource->getConnection()->delete(
            $this->table(),
            ['resolved_at IS NOT NULL', 'resolved_at < ?' => gmdate('Y-m-d H:i:s', time() - max(1, $days) * 86400)]
        );
    }

    private function findOpen(string $type, int $feedId): ?int
    {
        $db = $this->resource->getConnection();
        $id = $db->fetchOne($db->select()->from($this->table(), 'incident_id')
            ->where('type = ?', $type)->where('feed_id = ?', $feedId)->where('resolved_at IS NULL')->limit(1));
        return $id === false ? null : (int)$id;
    }

    private function table(): string
    {
        return $this->resource->getTableName('smcstylus_product_feed_incident');
    }
}
