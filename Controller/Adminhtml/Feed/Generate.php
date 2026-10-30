<?php
/**
 * SMCstylus_ProductFeed – Generate a feed.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Controller\Adminhtml\Feed;

use Magento\Backend\App\Action\Context;
use SMCstylus\ProductFeed\Model\FeedRepository;
use SMCstylus\ProductFeed\Model\RequestQueue;

/** Only queues the request; the scheduler generates it, never this web request. */
class Generate extends AbstractChange
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::generate';

    public function __construct(Context $context, FeedRepository $repository, private readonly RequestQueue $queue)
    {
        parent::__construct($context, $repository);
    }

    protected function apply(int $id): string
    {
        $feed = $this->repository->get($id);
        $this->queue->request($id, $this->userName());
        return (string)__('Queued: "%1" runs within a minute.', $feed->getName());
    }
}
