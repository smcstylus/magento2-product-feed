<?php
/**
 * SMCstylus_ProductFeed – SQL-capable condition.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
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
