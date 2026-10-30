<?php
/**
 * SMCstylus_ProductFeed – Batch context.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Product;

/**
 * What the rows of one batch share: the store, every product id involved (rows and their parents),
 * and a memo for bulk lookups that sources run once per batch.
 */
class Batch
{
    private array $memo = [];

    /**
     * @param int[] $ids
     * @param string[] $skus
     */
    public function __construct(
        public readonly int $storeId,
        public readonly array $ids,
        public readonly array $skus
    ) {
    }

    public function memo(string $key, callable $load)
    {
        if (!array_key_exists($key, $this->memo)) {
            $this->memo[$key] = $load();
        }
        return $this->memo[$key];
    }
}
