<?php
/**
 * SMCstylus_ProductFeed – Calculated value resolver.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Calculated;

use SMCstylus\ProductFeed\Model\Feed;
use SMCstylus\ProductFeed\Model\Product\Row;

interface CalculatedValueInterface
{
    public function value(Row $row, string $code, ?Feed $feed = null): string;
}
