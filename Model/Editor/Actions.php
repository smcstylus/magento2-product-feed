<?php
/**
 * SMCstylus_ProductFeed – Editor actions.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Editor;

use Magento\Framework\Exception\LocalizedException;
use SMCstylus\ProductFeed\Model\Delivery\Uploader;
use SMCstylus\ProductFeed\Model\FeedRepository;
use SMCstylus\ProductFeed\Model\Generator;
use SMCstylus\ProductFeed\Model\ResourceModel\Feed as FeedResource;
use SMCstylus\ProductFeed\Model\RunResult;

/** The editor's one-click actions; each controller checks its ACL resource and the POST, these do the work. */
class Actions
{
    public function __construct(
        private readonly FeedRepository $feeds,
        private readonly FeedResource $resource,
        private readonly Generator $generator,
        private readonly Uploader $uploader,
        private readonly FormSaver $saver
    ) {
    }

    /** Runs the feed now and lets the percentage thresholds through; an empty or broken file still never goes public. */
    public function publishAnyway(int $id, bool $confirmed): RunResult
    {
        if (!$confirmed) {
            throw new LocalizedException(__('Publishing anyway needs the confirmation.'));
        }
        $this->feeds->get($id);
        return $this->generator->generate($id, true);
    }

    public function regenerateToken(int $id): string
    {
        return $this->feeds->regenerateToken($id);
    }

    public function clearHostKey(int $id): void
    {
        $feed = $this->feeds->get($id);
        $feed->setSettings('delivery', ['host_key' => ''] + $feed->getSettings('delivery'));
        $this->resource->save($feed);
    }

    /**
     * @param array $posted the Delivery tab values as typed (nothing is saved); same rules as a save, so a new target
     *     needs ::manage and its own password
     * @throws \RuntimeException with the reason
     */
    public function testConnection(int $id, array $posted, bool $canManage): string
    {
        $feed = $this->feeds->get($id);
        $errors = $this->saver->applyDelivery($feed, $posted, $canManage);
        if ($errors) {
            throw new \RuntimeException(implode(' ', $errors));
        }
        return $this->uploader->test($feed);
    }
}
