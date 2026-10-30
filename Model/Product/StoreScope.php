<?php
/**
 * SMCstylus_ProductFeed – Store view emulation.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Product;

use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\App\Emulation;

class StoreScope
{
    private ?int $active = null;

    public function __construct(
        private readonly Emulation $emulation,
        private readonly State $state
    )
    {
    }

    /**
     * Runs the callback inside the frontend environment of a store view (locale, currency, tax defaults)
     * and always restores the previous environment. Wrap a whole batch for speed: nested calls for the
     * same store reuse the running emulation.
     */
    public function run(int $storeId, callable $fn)
    {
        if ($this->active === $storeId) {
            return $fn();
        }
        if ($this->active !== null) {
            throw new \LogicException('Store emulation for another store is already running');
        }
        $this->ensureArea();
        $this->emulation->startEnvironmentEmulation($storeId, \Magento\Framework\App\Area::AREA_FRONTEND, true);
        $this->active = $storeId;
        try {
            return $fn();
        } finally {
            $this->active = null;
            $this->emulation->stopEnvironmentEmulation();
        }
    }

    /** Emulation reads the design area; a bare CLI process has none until something sets it. */
    private function ensureArea(): void
    {
        try {
            $this->state->getAreaCode();
        } catch (LocalizedException $e) {
            $this->state->setAreaCode(\Magento\Framework\App\Area::AREA_FRONTEND);
        }
    }
}
