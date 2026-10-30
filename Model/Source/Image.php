<?php
/**
 * SMCstylus_ProductFeed – Image sources.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Source;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\ProductFeed\Model\Product\Row;

/** Absolute media URLs. gallery_N = Nth enabled gallery image other than the base image. */
class Image
{
    public const CODES = ['image_main', 'image_base', 'image_small', 'image_thumbnail'];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function value(Row $row, string $code): string
    {
        if (str_starts_with($code, 'gallery_all_')) {
            return $this->galleryAll($row)[(int)substr($code, 12) - 1] ?? '';
        }
        if (str_starts_with($code, 'gallery_')) {
            return $this->gallery($row)[(int)substr($code, 8) - 1] ?? '';
        }
        if ($code === 'image_main') {
            // the base image, else the first gallery image
            return $this->value($row, 'image_base') ?: ($this->galleryAll($row)[0] ?? '');
        }
        $attr = ['image_base' => 'image', 'image_small' => 'small_image', 'image_thumbnail' => 'thumbnail'][$code] ?? null;
        return $attr ? $this->url($row, (string)$row->product->getData($attr)) : '';
    }

    /** @return string[] */
    public function gallery(Row $row): array
    {
        $files = $row->batch->memo('gallery', function () use ($row) {
            $t = fn(string $n) => $this->resource->getTableName($n);
            $out = [];
            $db = $this->resource->getConnection();
            foreach ($db->fetchAll(
                "SELECT l.entity_id, m.value AS file,
                        COALESCE(s.position, d.position, 0) AS position,
                        COALESCE(s.disabled, d.disabled, 0) AS disabled
                 FROM {$t('catalog_product_entity_media_gallery')} m
                 JOIN {$t('catalog_product_entity_media_gallery_value_to_entity')} l ON l.value_id = m.value_id
                 LEFT JOIN {$t('catalog_product_entity_media_gallery_value')} d
                        ON d.value_id = m.value_id AND d.entity_id = l.entity_id AND d.store_id = 0
                 LEFT JOIN {$t('catalog_product_entity_media_gallery_value')} s
                        ON s.value_id = m.value_id AND s.entity_id = l.entity_id AND s.store_id = ?
                 WHERE m.media_type = 'image' AND m.disabled = 0 AND l.entity_id IN ({$db->quote($row->batch->ids)})
                 ORDER BY position, m.value_id",
                [$row->batch->storeId]
            ) as $r) {
                if (!(int)$r['disabled']) {
                    $out[(int)$r['entity_id']][] = (string)$r['file'];
                }
            }
            return $out;
        });
        $base = (string)$row->product->getData('image');
        // without a base role the first image is the main one (image_main) and is not repeated as an extra
        $base = in_array($base, ['', 'no_selection'], true) ? (string)(($files[$row->id()] ?? [''])[0]) : $base;
        $urls = [];
        foreach ($files[$row->id()] ?? [] as $file) {
            if ($file !== $base) {
                $urls[] = $this->url($row, $file);
            }
        }
        return $urls;
    }

    /**
     * Amasty's gallery: every enabled gallery row of the store and default scope, base image included, one entry
     * per value row (so a store override repeats the image), ordered by position then value id.
     *
     * @return string[]
     */
    public function galleryAll(Row $row): array
    {
        $files = $row->batch->memo('gallery_all', function () use ($row) {
            $t = fn(string $n) => $this->resource->getTableName($n);
            $db = $this->resource->getConnection();
            $out = [];
            foreach ($db->fetchAll(
                "SELECT l.entity_id, m.value AS file
                 FROM {$t('catalog_product_entity_media_gallery_value_to_entity')} l
                 JOIN {$t('catalog_product_entity_media_gallery')} m ON m.value_id = l.value_id
                 JOIN {$t('catalog_product_entity_media_gallery_value')} v
                      ON v.value_id = m.value_id AND v.entity_id = l.entity_id AND v.disabled = 0 AND v.store_id IN (0, ?)
                 WHERE l.entity_id IN ({$db->quote($row->batch->ids)})
                 ORDER BY v.position ASC, l.value_id ASC",
                [$row->batch->storeId]
            ) as $r) {
                $out[(int)$r['entity_id']][] = (string)$r['file'];
            }
            return $out;
        });
        return array_map(fn(string $f) => $this->url($row, $f), $files[$row->id()] ?? []);
    }

    private function url(Row $row, string $file): string
    {
        if ($file === '' || $file === 'no_selection') {
            return '';
        }
        $store = $this->storeManager->getStore($row->batch->storeId);
        return $store->getBaseUrl(UrlInterface::URL_TYPE_MEDIA, $store->isFrontUrlSecure())
            . 'catalog/product/' . ltrim($file, '/');
    }
}
