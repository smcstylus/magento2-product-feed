<?php
/**
 * SMCstylus_ProductFeed – Value resolver.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Source;

use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\ProductFeed\Model\Calculated\CalculatedValueInterface;
use SMCstylus\ProductFeed\Model\Feed;
use SMCstylus\ProductFeed\Model\Field\Definition;
use SMCstylus\ProductFeed\Model\Modifier\ChainInterface;
use SMCstylus\ProductFeed\Model\Product\Row;
use SMCstylus\ProductFeed\Model\Product\StoreScope;

class Resolver
{
    public function __construct(
        private readonly AttributeSource $attributes,
        private readonly ComputedSource $computed,
        private readonly CalculatedValueInterface $calculated,
        private readonly ChainInterface $chain,
        private readonly StoreScope $scope,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Value of a field for a row: source, parent mode, modifiers, then prefix/suffix (only around a non-empty value).
     * Repeat fields give a list of non-empty values. Group and raw fields have no value of their own.
     *
     * @return string|string[]
     */
    public function value(Row $row, Definition $d, Feed $feed): string|array
    {
        if (!in_array($d->type, ['field', 'static', 'repeat'], true)) {
            return '';
        }
        return $this->scope->run($feed->getStoreId(), function () use ($row, $d, $feed) {
            $ctx = $this->context($feed);
            if ($d->type === 'repeat') {
                $items = $d->repeat['from'] === 'gallery'
                    ? $this->galleryValues($row, $d, $feed)
                    : array_map('trim', explode(',', $this->source($row, $d, $feed)));
                $out = [];
                foreach ($items as $item) {
                    $v = $this->finish($item, $d, $ctx);
                    if ($v !== '') {
                        $out[] = $v;
                    }
                }
                return $out;
            }
            return $this->finish($this->source($row, $d, $feed), $d, $ctx);
        });
    }

    private function finish(string $value, Definition $d, array $ctx): string
    {
        $value = $this->chain->apply($value, $d->modifiers, $ctx);
        return $value === '' ? '' : $d->prefix . $value . $d->suffix;
    }

    private function source(Row $row, Definition $d, Feed $feed): string
    {
        $own = $this->raw($row, $d, $feed);
        if ($d->parent === 'yes' && $row->parent) {
            return $this->raw($row->parent, $d, $feed);
        }
        if ($d->parent === 'if_empty' && $own === '' && $row->parent) {
            return $this->raw($row->parent, $d, $feed);
        }
        return $own;
    }

    private function raw(Row $row, Definition $d, Feed $feed): string
    {
        $code = $d->source['code'];
        return match ($d->source['kind']) {
            'static' => $code,
            'attribute' => $this->attribute($row, $code),
            'computed' => $this->withUtm($this->computed->value($row, $code, $feed), $code, $feed),
            'calculated' => $this->calculated->value($row, $code, $feed),
            default => '',
        };
    }

    /** The Analytics tab's utm_* values go on the product URL sources (before the #options of a variant link). */
    private function withUtm(string $url, string $code, Feed $feed): string
    {
        $utm = [];
        $set = (array)$feed->getSettings('analytics');
        foreach (['source', 'medium', 'campaign', 'term', 'content'] as $k) {
            (string)($set[$k] ?? '') !== '' && $utm['utm_' . $k] = (string)$set[$k];
        }
        if ($url === '' || !$utm || !in_array($code, Url::CODES, true)) {
            return $url;
        }
        [$base, $hash] = array_pad(explode('#', $url, 2), 2, null);
        return $base . (str_contains($base, '?') ? '&' : '?') . http_build_query($utm, '', '&', PHP_QUERY_RFC3986) . ($hash !== null ? '#' . $hash : '');
    }

    /** "a|b|c": the first attribute with a value. */
    private function attribute(Row $row, string $code): string
    {
        foreach (explode('|', $code) as $one) {
            $v = $this->attributes->value($row, trim($one));
            if ($v !== '') {
                return $v;
            }
        }
        return '';
    }

    /** @return string[] */
    private function galleryValues(Row $row, Definition $d, Feed $feed): array
    {
        $out = [];
        for ($i = 1; $i <= min(10, max(1, $d->repeat['max'])); $i++) {
            $out[] = $this->computed->value($d->parent === 'yes' && $row->parent ? $row->parent : $row, 'gallery_' . $i, $feed);
        }
        return $out;
    }

    private function context(Feed $feed): array
    {
        $store = $this->storeManager->getStore($feed->getStoreId());
        return [
            'store_id' => $feed->getStoreId(),
            'store_code' => (string)$store->getCode(),
            'currency' => (string)$store->getDefaultCurrencyCode(),
            'format' => $feed->getSettings('format'),
            'feed_id' => (int)$feed->getId(),
            // set by the generator once per run; keeps per-run modifier warnings apart
            'run_id' => (string)$feed->getData('run_id'),
        ];
    }
}
