<?php
/**
 * SMCstylus_ProductFeed – Computed source.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Source;

use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use SMCstylus\ProductFeed\Model\Feed;
use SMCstylus\ProductFeed\Model\Product\Row;

/** Dispatches the computed codes to their source classes. */
class ComputedSource
{
    private const EPOCH_START = '1978-01-01T00:00';
    private const EPOCH_END = '2038-01-01T00:00';

    public function __construct(
        private readonly Price $price,
        private readonly Stock $stock,
        private readonly Url $url,
        private readonly Image $image,
        private readonly Category $category,
        private readonly StoreManagerInterface $storeManager,
        private readonly TimezoneInterface $timezone
    ) {
    }

    public function value(Row $row, string $code, Feed $feed): string
    {
        return match (true) {
            in_array($code, Price::CODES, true) => $this->price->value($row, $code, $feed),
            in_array($code, Stock::CODES, true) => $this->stock->value($row, $code),
            in_array($code, Url::CODES, true) => $this->url->value($row, $code),
            in_array($code, Image::CODES, true) || (bool)preg_match('/^gallery_(all_)?([1-9]|10)$/', $code) => $this->image->value($row, $code),
            in_array($code, Category::CODES, true) => $this->category->value($row, $code, $feed),
            $code === 'item_group_id' => $row->parent ? (string)$row->parent->product->getSku() : '',
            $code === 'sale_price_effective_date' => $this->effectiveDate($row),
            $code === 'store_code' => (string)$this->storeManager->getStore($feed->getStoreId())->getCode(),
            $code === 'currency_code' => (string)$this->storeManager->getStore($feed->getStoreId())->getDefaultCurrencyCode(),
            default => '',
        };
    }

    /** Google interval "from/to" in the store timezone; a missing side uses the 1978 / 2038 bounds. */
    private function effectiveDate(Row $row): string
    {
        // the interval belongs to the sale price; without one Google would get dates for nothing
        if ((string)$row->product->getData('special_price') === '') {
            return '';
        }
        $from = (string)$row->product->getData('special_from_date');
        $to = (string)$row->product->getData('special_to_date');
        if ($from === '' && $to === '') {
            return '';
        }
        $tz = new \DateTimeZone($this->timezone->getConfigTimezone('store', $row->batch->storeId));
        $fmt = static fn(string $d, string $time) => (new \DateTimeImmutable(substr($d, 0, 10) . ' ' . $time, $tz))->format('Y-m-d\TH:iO');
        return ($from !== '' ? $fmt($from, '00:00') : self::EPOCH_START)
            . '/' . ($to !== '' ? $fmt($to, '23:59') : self::EPOCH_END);
    }
}
