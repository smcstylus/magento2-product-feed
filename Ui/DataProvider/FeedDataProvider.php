<?php
/**
 * SMCstylus_ProductFeed – Feeds list data.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Ui\DataProvider;

use Magento\Framework\Api\Filter;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Ui\DataProvider\AbstractDataProvider;
use SMCstylus\ProductFeed\Model\Config;
use SMCstylus\ProductFeed\Model\FeedRepository;
use SMCstylus\ProductFeed\Model\ResourceModel\Feed\CollectionFactory;
use SMCstylus\ProductFeed\Model\State\FeedState;

/** One row per feed. State and "read by" are computed, so filtering, sorting and paging happen here (few feeds). */
class FeedDataProvider extends AbstractDataProvider
{
    private const SORTABLE = ['feed_id', 'name', 'channel', 'state', 'mode', 'published_at'];

    private array $filters = [];
    private string $sortField = 'name';
    private string $sortDir = 'asc';
    private int $offset = 0;
    private ?int $size = null;

    public function __construct(
        string $name,
        string $primaryFieldName,
        string $requestFieldName,
        CollectionFactory $collectionFactory,
        private readonly FeedRepository $repository,
        private readonly FeedState $feedState,
        private readonly Config $config,
        private readonly ResourceConnection $resource,
        private readonly TimezoneInterface $timezone,
        private readonly StoreManagerInterface $storeManager,
        private readonly AuthorizationInterface $authorization,
        array $meta = [],
        array $data = []
    ) {
        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);
        $this->collection = $collectionFactory->create();
    }

    public function addFilter(Filter $filter)
    {
        $this->filters[$filter->getField()] = (string)$filter->getValue();
    }

    public function addOrder($field, $direction)
    {
        $this->sortField = in_array($field, self::SORTABLE, true) ? $field : 'name';
        $this->sortDir = strtolower((string)$direction) === 'desc' ? 'desc' : 'asc';
    }

    /** The grid passes the current page number as "offset". */
    public function setLimit($offset, $size)
    {
        $this->size = max(1, (int)$size);
        $this->offset = (max(1, (int)$offset) - 1) * $this->size;
    }

    public function getData()
    {
        $rows = $this->getRows($this->filters);
        return ['totalRecords' => count($rows), 'items' => array_slice($rows, $this->offset, $this->size)];
    }

    /** @return int[] feed ids matching the filters (for "select all" mass actions) */
    public function matchingIds(array $filters): array
    {
        return array_map(static fn(array $r) => (int)$r['feed_id'], $this->getRows($filters));
    }

    /**
     * Without a "used" filter only feeds in use are listed: read within the unused window, plus feeds that never
     * ran or failed (a new feed must not vanish from the list). used=all lists every feed, used=0 the unread ones.
     */
    public function getRows(array $filters, ?int $now = null): array
    {
        // choosing a state means the user wants to see that state, so the "in use" default steps aside
        $used = $filters['used'] ?? '1';
        if ($used === '1' && ($filters['state'] ?? '') !== '') {
            $used = 'all';
        }
        $rows = array_filter($this->buildRows($now ?? time()), static function (array $r) use ($filters, $used): bool {
            if (($used === '0' && $r['used']) || ($used !== '0' && $used !== 'all' && !$r['visible'])) {
                return false;
            }
            foreach (['state', 'mode'] as $exact) {
                if (($filters[$exact] ?? '') !== '' && $r[$exact] !== $filters[$exact]) {
                    return false;
                }
            }
            foreach (['name', 'channel'] as $like) {
                // the grid's text filter sends the value wrapped in %...% (SQL "like")
                $needle = trim((string)($filters[$like] ?? ''), '%');
                if ($needle !== '' && stripos($r[$like], $needle) === false) {
                    return false;
                }
            }
            return true;
        });
        $f = $this->sortField;
        $dir = $this->sortDir === 'desc' ? -1 : 1;
        usort($rows, static fn(array $x, array $y) => $dir * (strnatcasecmp((string)$x[$f], (string)$y[$f]) ?: $x['feed_id'] <=> $y['feed_id']));
        return $rows;
    }

    private function buildRows(int $now): array
    {
        $db = $this->resource->getConnection();
        $reads = [];
        foreach ($db->fetchAll(
            $db->select()->from($this->resource->getTableName('smcstylus_product_feed_download'), ['feed_id', 'agent_class', 'at' => 'MAX(at)'])
                ->where('http_status < ?', 400)->group(['feed_id', 'agent_class'])->order('MAX(at) DESC')
        ) as $r) {
            $reads[(int)$r['feed_id']][] = ['class' => $r['agent_class'] !== '' ? $r['agent_class'] : 'other', 'at' => $r['at']];
        }
        $rows = [];
        foreach ($this->repository->listAll() as $feed) {
            $id = (int)$feed->getId();
            $last = $reads[$id][0]['at'] ?? null;
            $state = $this->feedState->of($feed, $last ? [$last] : [], $now);
            $published = $feed->getPublishedAt();
            $used = $last !== null && strtotime($last . ' UTC') >= $now - $this->config->getUnusedDays() * 86400;
            $rows[] = [
                'feed_id' => $id,
                'name' => $feed->getName(),
                'filename' => $feed->getFilename(),
                'store' => $this->storeLabel($feed->getStoreId()),
                'channel' => $feed->getChannel(),
                'format' => $feed->getFormat(),
                'state' => $state,
                'days_behind' => $state === 'stale' && $published ? (int)floor(($now - strtotime($published . ' UTC')) / 86400) : null,
                'published_at' => $published ? $this->local($published) : '',
                'published_count' => $feed->getPublishedCount(),
                'skipped_count' => $feed->getSkippedCount(),
                'read_by' => $last ? $reads[$id][0]['class'] . ' · ' . $this->local($last) : '',
                'read_recent' => array_slice(array_column($reads[$id] ?? [], 'class'), 0, 3),
                'mode' => $feed->getMode(),
                'is_active' => $feed->getIsActive(),
                'used' => $used,
                'visible' => $used || in_array($state, ['never', 'error'], true),
                // the link carries the secret token: only who can edit gets it, so it is not in the JSON for others
                'url' => $published && $this->authorization->isAllowed('SMCstylus_ProductFeed::edit') ? $this->repository->publicUrl($feed) : '',
            ];
        }
        return $rows;
    }

    private function local(string $utc): string
    {
        return $this->timezone->date(new \DateTime($utc, new \DateTimeZone('UTC')))->format('Y-m-d H:i');
    }

    private function storeLabel(int $storeId): string
    {
        try {
            return $storeId > 0 ? $this->storeManager->getStore($storeId)->getName() : (string)__('All stores');
        } catch (\Throwable $e) {
            return '#' . $storeId;
        }
    }
}
