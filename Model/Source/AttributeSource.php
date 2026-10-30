<?php
/**
 * SMCstylus_ProductFeed – Attribute source.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Source;

use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\Source\Table;
use Magento\Framework\App\ResourceConnection;
use SMCstylus\ProductFeed\Model\Product\Row;

/** Raw attribute values; select, multiselect and boolean attributes give the labels of the feed's store view. */
class AttributeSource
{
    /** @var array<string, array<string, string>> "attributeId:storeId" => option id => label */
    private array $labels = [];

    public function __construct(
        private readonly EavConfig $eav,
        private readonly ResourceConnection $resource
    ) {
    }

    public function value(Row $row, string $code): string
    {
        $raw = $row->product->getData($code);
        if ($raw === null || $raw === '') {
            return '';
        }
        if (is_array($raw)) {
            $raw = implode(',', $raw);
        }
        $attribute = $this->eav->getAttribute('catalog_product', $code);
        $input = (string)$attribute->getFrontendInput();
        if (in_array($input, ['select', 'multiselect', 'boolean'], true) && $attribute->getId()) {
            $map = $this->options($attribute, $row->batch->storeId);
            $out = [];
            foreach (explode(',', (string)$raw) as $id) {
                if ($id !== '') {
                    $out[] = $map[$id] ?? '';
                }
            }
            return implode(', ', array_filter($out, 'strlen'));
        }
        if ($attribute->getBackendType() === 'decimal' && is_numeric($raw)) {
            return $input === 'price'
                ? number_format((float)$raw, 2, '.', '')
                : rtrim(rtrim(number_format((float)$raw, 6, '.', ''), '0'), '.');
        }
        return (string)$raw;
    }

    /** @return array<string, string> option id => label (store label, else admin label) */
    private function options(\Magento\Eav\Model\Entity\Attribute\AbstractAttribute $attribute, int $storeId): array
    {
        $key = $attribute->getId() . ':' . $storeId;
        if (isset($this->labels[$key])) {
            return $this->labels[$key];
        }
        $map = [];
        $source = $attribute->getSource();
        if (!$attribute->getSourceModel() || $source instanceof Table) {
            $t = fn(string $n) => $this->resource->getTableName($n);
            foreach ($this->resource->getConnection()->fetchAll(
                "SELECT o.option_id, COALESCE(NULLIF(s.value, ''), d.value) AS label
                 FROM {$t('eav_attribute_option')} o
                 LEFT JOIN {$t('eav_attribute_option_value')} d ON d.option_id = o.option_id AND d.store_id = 0
                 LEFT JOIN {$t('eav_attribute_option_value')} s ON s.option_id = o.option_id AND s.store_id = ?
                 WHERE o.attribute_id = ?",
                [$storeId, (int)$attribute->getId()]
            ) as $r) {
                $map[(string)$r['option_id']] = (string)$r['label'];
            }
        } else {
            foreach ($source->getAllOptions(false) as $o) {
                if (!is_array($o['value'] ?? null)) {
                    $map[(string)$o['value']] = (string)$o['label'];
                }
            }
        }
        return $this->labels[$key] = $map;
    }
}
