<?php
/**
 * SMCstylus_ProductFeed – Price sources.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Source;

use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Customer\Api\GroupRepositoryInterface;
use Magento\Customer\Model\Group;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Model\Calculation;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductFeed\Model\Feed;
use SMCstylus\ProductFeed\Model\Product\Row;

/**
 * Prices as a guest (customer group 0) in the feed store's display currency. Tax goes through Magento's
 * own Catalog helper (store tax destination, price_includes_tax, tax class); settings.format.tax picks incl|excl.
 */
class Price
{
    public const CODES = ['price', 'final_price', 'special_price', 'regular_price', 'min_price', 'max_price', 'tax_percent', 'sale_price_if_lower'];

    /** @var array<string, true> currency pairs without a rate that were already logged */
    private array $logged = [];

    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly Calculation $calculation,
        private readonly CatalogHelper $catalogHelper,
        private readonly GroupRepositoryInterface $groupRepository,
        private readonly CollectionFactory $collectionFactory,
        private readonly ResourceConnection $resource,
        private readonly LoggerManager $loggerManager
    ) {
    }

    public function value(Row $row, string $code, Feed $feed): string
    {
        if ($code === 'sale_price_if_lower') {
            // Google wants the regular price in g:price and a sale price only when it really is lower
            $regular = (float)$this->value($row, 'regular_price', $feed);
            $final = (float)$this->value($row, 'final_price', $feed);
            return $final > 0 && $final < $regular ? number_format($final, 2, '.', '') : '';
        }
        $store = $this->storeManager->getStore($feed->getStoreId());
        $product = $row->product;
        $product->setCustomerGroupId(Group::NOT_LOGGED_IN_ID);
        $ctc = $this->customerTaxClass();
        if ($code === 'tax_percent') {
            $request = $this->calculation->getRateRequest(null, null, $ctc, $store);
            $request->setProductClassId((int)$product->getTaxClassId());
            return (string)(float)$this->calculation->getRate($request);
        }
        $info = $product->getPriceInfo();
        // raw catalog prices: the helper knows whether they include tax
        $raw = match ($code) {
            'price', 'regular_price' => $info->getPrice('regular_price')->getValue(),
            'final_price' => $info->getPrice('final_price')->getValue(),
            'special_price' => $info->getPrice('special_price')->getValue(),
            'min_price' => $this->range($row, $feed)[0],
            'max_price' => $this->range($row, $feed)[1],
            default => null,
        };
        if (!$raw) {
            return '';
        }
        $incl = ($feed->getSettings('format')['tax'] ?? 'incl') !== 'excl';
        $value = (float)$this->catalogHelper->getTaxPrice($product, (float)$raw, $incl, null, null, $ctc, $store, null, false);
        if ($store->getBaseCurrencyCode() !== $store->getDefaultCurrencyCode()) {
            $rate = (float)$store->getBaseCurrency()->getRate($store->getDefaultCurrencyCode());
            if ($rate <= 0) {
                $this->logOnce($feed, $store->getBaseCurrencyCode(), $store->getDefaultCurrencyCode());
                return '';
            }
            $value *= $rate;
        }
        return number_format(round($value, 2), 2, '.', '');
    }

    /** Tax class of the NOT LOGGED IN group, the buyer the feed prices are for. */
    private function customerTaxClass(): int
    {
        return (int)$this->groupRepository->getById(Group::NOT_LOGGED_IN_ID)->getTaxClassId();
    }

    private function logOnce(Feed $feed, string $from, string $to): void
    {
        $key = $feed->getId() . ":$from>$to";
        if (!isset($this->logged[$key])) {
            $this->logged[$key] = true;
            $this->loggerManager->getForModule('SMCstylus_ProductFeed')
                ->error("No currency rate $from -> $to for feed {$feed->getId()}: prices left empty");
        }
    }

    /**
     * Lowest and highest raw final price; a configurable spans its enabled children of the store,
     * loaded for every configurable of the batch at once.
     *
     * @return array{0: float, 1: float}
     */
    private function range(Row $row, Feed $feed): array
    {
        $product = $row->product;
        $own = (float)$product->getPriceInfo()->getPrice('final_price')->getValue();
        if ($product->getTypeId() !== 'configurable') {
            return [$own, $own];
        }
        $prices = $row->batch->memo('child_prices', function () use ($row) {
            $db = $this->resource->getConnection();
            $links = [];
            foreach ($db->fetchAll(
                'SELECT parent_id, product_id FROM ' . $this->resource->getTableName('catalog_product_super_link')
                . ' WHERE parent_id IN (' . $db->quote($row->batch->ids) . ')'
            ) as $r) {
                $links[(int)$r['product_id']][] = (int)$r['parent_id'];
            }
            $out = [];
            if ($links) {
                $c = $this->collectionFactory->create();
                $c->setStoreId($row->batch->storeId)->addStoreFilter($row->batch->storeId)
                    ->addAttributeToSelect(['price', 'special_price', 'special_from_date', 'special_to_date', 'tax_class_id'])
                    ->addAttributeToFilter('status', 1)
                    ->addFieldToFilter('entity_id', ['in' => array_keys($links)]);
                /** @var Product $child */
                foreach ($c->getItems() as $child) {
                    $child->setCustomerGroupId(Group::NOT_LOGGED_IN_ID);
                    $price = (float)$child->getPriceInfo()->getPrice('final_price')->getValue();
                    foreach ($links[(int)$child->getId()] as $parentId) {
                        $out[$parentId][] = $price;
                    }
                }
            }
            return $out;
        });
        $list = $prices[$row->id()] ?? [];
        return $list ? [min($list), max($list)] : [$own, $own];
    }
}
