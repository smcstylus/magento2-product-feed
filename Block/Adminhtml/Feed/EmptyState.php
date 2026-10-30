<?php
/**
 * SMCstylus_ProductFeed – Feeds list empty state.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Block\Adminhtml\Feed;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use SMCstylus\ProductFeed\Model\FeedRepository;

class EmptyState extends Template
{
    public function __construct(Context $context, private readonly FeedRepository $repository, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public function hasFeeds(): bool
    {
        return $this->repository->listAll() !== [];
    }

    public function wizardUrl(): string
    {
        return $this->getUrl('smcproductfeed/wizard/index');
    }
}
