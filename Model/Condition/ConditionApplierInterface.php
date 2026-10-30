<?php
/**
 * SMCstylus_ProductFeed – Product condition applier.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Condition;

use Magento\Catalog\Model\ResourceModel\Product\Collection;
use SMCstylus\ProductFeed\Model\Feed;

interface ConditionApplierInterface
{
    /** Narrows the batch collection to the products the feed selects. */
    public function apply(Collection $collection, Feed $feed): void;

    /**
     * Drops loaded rows that conditions SQL could not express.
     *
     * @param \SMCstylus\ProductFeed\Model\Product\Row[] $rows
     * @return \SMCstylus\ProductFeed\Model\Product\Row[]
     */
    public function postFilter(array $rows, Feed $feed): array;
}
