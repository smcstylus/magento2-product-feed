<?php
/**
 * SMCstylus_ProductFeed – Modifier chain.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Modifier;

interface ChainInterface
{
    /**
     * @param string[] $modifiers Amasty syntax: name[:arg[^arg2]]
     * @param array $ctx store_id, store_code, currency, feed_id
     */
    public function apply(string $value, array $modifiers, array $ctx): string;
}
