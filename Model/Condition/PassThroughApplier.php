<?php
/**
 * SMCstylus_ProductFeed – Pass-through condition applier.
 *
 * @author    Mihai-Călin SIMION <smcstylus@gmail.com> | https://www.smcstylus.com
 * @copyright Copyright (c) 2026 Mihai-Călin SIMION
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Condition;

use Magento\Catalog\Model\ResourceModel\Product\Collection;
use SMCstylus\ProductFeed\Model\Feed;

class PassThroughApplier implements ConditionApplierInterface
{
    public function apply(Collection $collection, Feed $feed): void
    {
    }

    public function postFilter(array $rows, Feed $feed): array
    {
        return $rows;
    }
}
