<?php
/**
 * SMCstylus_ProductFeed – Feed collection.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\ResourceModel\Feed;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use SMCstylus\ProductFeed\Model\Feed;
use SMCstylus\ProductFeed\Model\ResourceModel\Feed as FeedResource;

class Collection extends AbstractCollection
{
    protected $_idFieldName = 'feed_id';

    protected function _construct(): void
    {
        $this->_init(Feed::class, FeedResource::class);
    }

    protected function _afterLoad()
    {
        // JSON columns come back as strings; items go through the resource decode
        foreach ($this->_items as $item) {
            $this->getResource()->decodeJson($item);
        }
        return parent::_afterLoad();
    }
}
