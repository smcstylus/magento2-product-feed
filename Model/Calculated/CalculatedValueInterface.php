<?php
/**
 * SMCstylus_ProductFeed – Calculated value resolver.
 *
 * @author    Mihai-Călin SIMION <smcstylus@gmail.com> | https://www.smcstylus.com
 * @copyright Copyright (c) 2026 Mihai-Călin SIMION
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
