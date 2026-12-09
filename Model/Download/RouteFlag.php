<?php
/**
 * SMCstylus_ProductFeed – Marks a request as matched by the download router.
 *
 * @author    Mihai-Călin SIMION <smcstylus@gmail.com> | https://www.smcstylus.com
 * @copyright Copyright (c) 2026 Mihai-Călin SIMION
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Download;

/** Set only by this module's router; one instance per request, so it cannot be forged from a URL. */
class RouteFlag
{
    private bool $matched = false;

    public function mark(): void
    {
        $this->matched = true;
    }

    public function isMarked(): bool
    {
        return $this->matched;
    }
}
