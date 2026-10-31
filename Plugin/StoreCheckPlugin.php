<?php
/**
 * SMCstylus_ProductFeed – Lets a feed download pass the "store is not active" check.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Plugin;

use Magento\Framework\App\ActionInterface;
use Magento\Store\App\Action\Plugin\StoreCheck;
use SMCstylus\ProductFeed\Model\Download\RouteFlag;

class StoreCheckPlugin
{
    public function __construct(private readonly RouteFlag $flag)
    {
    }

    /**
     * Skips the check only for this module's download action, matched by its own router (RouteFlag). The token identifies the
     * feed, not the store the request arrived on; Model\Download\Server answers 404 for an unknown or inactive feed
     * and, with the setting off, for a feed of a disabled store view, so the visitor never sees an exception page.
     */
    public function aroundBeforeExecute(StoreCheck $subject, callable $proceed, ActionInterface $action): void
    {
        if ($this->flag->isMarked()) {
            return;
        }
        $proceed($action);
    }
}
