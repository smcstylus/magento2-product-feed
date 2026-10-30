<?php
/**
 * SMCstylus_ProductFeed – Editor source picker data.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Editor;

use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory as AttributeCollectionFactory;
use Magento\Framework\App\ResourceConnection;
use SMCstylus\ProductFeed\Model\Modifier\Names;
use SMCstylus\ProductFeed\Model\Source\Category;
use SMCstylus\ProductFeed\Model\Source\Price;
use SMCstylus\ProductFeed\Model\Source\Stock;
use SMCstylus\ProductFeed\Model\Source\Url;

/** Everything the Content tab can pick from: product attributes, computed values, calculated fields, modifiers. */
class SourceCatalog
{
    private const LABELS = [
        'price' => 'Price', 'final_price' => 'Final price', 'special_price' => 'Special price', 'regular_price' => 'Regular price',
        'min_price' => 'Minimum price', 'max_price' => 'Maximum price', 'tax_percent' => 'Tax percent',
        'sale_price_if_lower' => 'Sale price (only when lower than regular)', 'stock_status' => 'Stock status',
        'qty' => 'Quantity', 'salable_qty' => 'Salable quantity', 'url_short' => 'URL (short)', 'url_category' => 'URL (with category)',
        'url_variant' => 'URL (child of a configurable, options preselected)', 'image_main' => 'Image (base, else the first of the gallery)', 'image_base' => 'Image (base)',
        'image_small' => 'Image (small)', 'image_thumbnail' => 'Image (thumbnail)', 'category_path' => 'Category path',
        'category_deepest' => 'Category (deepest)', 'category_mapped' => 'Category (mapped, Categories Mapping)',
        'item_group_id' => 'Item group id (parent SKU)', 'sale_price_effective_date' => 'Sale price effective date',
        'store_code' => 'Store code', 'currency_code' => 'Currency code',
    ];

    public function __construct(
        private readonly AttributeCollectionFactory $attributes,
        private readonly ResourceConnection $resource
    ) {
    }

    /** @return array{attribute: array, computed: array, calculated: array, modifiers: string[]} each list item {code, label} */
    public function all(): array
    {
        $attributes = [];
        foreach ($this->attributes->create()->setOrder('attribute_code', 'ASC') as $a) {
            $label = (string)$a->getFrontendLabel();
            $attributes[] = ['code' => (string)$a->getAttributeCode(), 'label' => $label !== '' ? $label : (string)$a->getAttributeCode()];
        }
        $computed = [];
        foreach (array_merge(Price::CODES, Stock::CODES, Url::CODES, ['image_main', 'image_base', 'image_small', 'image_thumbnail'], Category::CODES,
            ['item_group_id', 'sale_price_effective_date', 'store_code', 'currency_code']) as $code) {
            $computed[] = ['code' => $code, 'label' => (string)__(self::LABELS[$code] ?? $code)];
        }
        for ($i = 1; $i <= 10; $i++) {
            $computed[] = ['code' => 'gallery_' . $i, 'label' => (string)__('Gallery image %1 (without the base image)', $i)];
        }
        for ($i = 1; $i <= 10; $i++) {
            $computed[] = ['code' => 'gallery_all_' . $i, 'label' => (string)__('Gallery image %1 (every gallery row, base image included)', $i)];
        }
        $db = $this->resource->getConnection();
        $calculated = array_map(
            static fn(array $r) => ['code' => (string)$r['code'], 'label' => (string)$r['name']],
            $db->fetchAll('SELECT code, name FROM ' . $this->resource->getTableName('smcstylus_product_feed_calculated') . ' ORDER BY name')
        );
        return ['attribute' => $attributes, 'computed' => $computed, 'calculated' => $calculated, 'modifiers' => Names::ALL];
    }
}
