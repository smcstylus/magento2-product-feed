<?php
/**
 * SMCstylus_ProductFeed – Editor field preview.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Editor;

use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use SMCstylus\ProductFeed\Model\FeedRepository;
use SMCstylus\ProductFeed\Model\Product\BatchProvider;
use SMCstylus\ProductFeed\Model\Product\StoreScope;
use SMCstylus\ProductFeed\Model\Writer\RowBuilder;

/** The Content tab's live example: the unsaved editor state resolved for one product. */
class FieldPreviewer
{
    public function __construct(
        private readonly FeedRepository $feeds,
        private readonly FormSaver $saver,
        private readonly BatchProvider $batches,
        private readonly RowBuilder $rowBuilder,
        private readonly StoreScope $scope,
        private readonly ProductResource $productResource
    ) {
    }

    /**
     * @return array{sku: string, name: string, rows: array<int, array{path: string, tag: string, value: string}>, error?: string}
     */
    public function preview(int $feedId, array $post, string $sku): array
    {
        $feed = $this->feeds->get($feedId);
        $errors = $this->saver->apply($feed, $post);
        if (isset($errors['fields']) || isset($errors['store_id'])) {
            return ['sku' => $sku, 'name' => '', 'rows' => [], 'error' => implode(' ', (array)($errors['fields'] ?? $errors['store_id']))];
        }
        $sku = trim($sku);
        $ids = null;
        if ($sku !== '') {
            $found = (int)$this->productResource->getIdBySku($sku);
            if ($found === 0) {
                return ['sku' => $sku, 'name' => '', 'rows' => [], 'error' => (string)__('No product with the SKU "%1".', $sku)];
            }
            $ids = [$found];
        }
        foreach ($this->batches->batches($feed, $ids, 1) as $batch) {
            $row = $batch[0];
            $rows = [];
            $this->scope->run($feed->getStoreId(), function () use ($row, $feed, &$rows): void {
                $this->flatten($this->rowBuilder->build($row, $feed), '', $rows);
            });
            return ['sku' => (string)$row->product->getSku(), 'name' => (string)$row->product->getName(), 'rows' => $rows];
        }
        return ['sku' => $sku, 'name' => '', 'rows' => [], 'error' => $sku === ''
            ? (string)__('No product matches this feed yet.')
            : (string)__('The product "%1" is not part of this feed (store view or conditions leave it out).', $sku)];
    }

    private function flatten(array $entries, string $prefix, array &$rows): void
    {
        foreach ($entries as $i => $e) {
            $path = $prefix . $i;
            $d = $e['def'];
            if ($d->type === 'group') {
                $rows[] = ['path' => $path, 'tag' => $d->tag, 'value' => ''];
                $this->flatten($e['value'], $path . '.', $rows);
                continue;
            }
            $rows[] = ['path' => $path, 'tag' => $d->tag, 'value' => is_array($e['value']) ? implode(' | ', $e['value']) : (string)$e['value']];
        }
    }
}
