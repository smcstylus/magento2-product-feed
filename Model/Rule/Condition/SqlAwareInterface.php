<?php
/**
 * SMCstylus_ProductFeed – SQL-capable condition.
 *
 * @author    Mihai-Călin SIMION <smcstylus@gmail.com> | https://www.smcstylus.com
 * @copyright Copyright (c) 2026 Mihai-Călin SIMION
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Rule\Condition;

interface SqlAwareInterface
{
    /** WHERE fragment over the collection's `e` alias for the store view, or null when it cannot be expressed in SQL. */
    public function toSql(int $storeId): ?string;
}
