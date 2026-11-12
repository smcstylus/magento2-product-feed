<?php
/**
 * SMCstylus_ProductFeed – Row builder.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Writer;

use SMCstylus\ProductFeed\Model\Feed;
use SMCstylus\ProductFeed\Model\Output\GoogleItemGuard;
use SMCstylus\ProductFeed\Model\Product\Row;
use SMCstylus\ProductFeed\Model\Source\Resolver;

/** Resolves a product row against the feed definitions so the writers stay pure. */
class RowBuilder
{
    public function __construct(private readonly Resolver $resolver, private readonly GoogleItemGuard $guard)
    {
    }

    /** @return array<int, array{def: \SMCstylus\ProductFeed\Model\Field\Definition, value: string|array}> */
    public function build(Row $row, Feed $feed): array
    {
        // Google sale/availability sanity on the finished row; CSV keeps its columns, XML drops the elements
        return $this->guard->apply($this->walk($row, $feed, $feed->getFields()), $feed->getChannel() === 'google', $feed->getFormat() !== 'xml');
    }

    private function walk(Row $row, Feed $feed, array $defs): array
    {
        $out = [];
        foreach ($defs as $d) {
            $out[] = ['def' => $d, 'value' => $d->type === 'group'
                ? $this->walk($row, $feed, $d->children)
                : $this->resolver->value($row, $d, $feed)];
        }
        return $out;
    }
}
