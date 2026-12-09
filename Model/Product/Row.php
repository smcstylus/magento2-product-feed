<?php
/**
 * SMCstylus_ProductFeed – Product row.
 *
 * @author    Mihai-Călin SIMION <smcstylus@gmail.com> | https://www.smcstylus.com
 * @copyright Copyright (c) 2026 Mihai-Călin SIMION
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Product;

use Magento\Catalog\Model\Product;

class Row
{
    public function __construct(
        public readonly Product $product,
        public readonly ?Row $parent,
        public readonly Batch $batch
    ) {
    }

    public function id(): int
    {
        return (int)$this->product->getId();
    }
}
