<?php
/**
 * SMCstylus_ProductFeed – Writer provider.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Writer;

use SMCstylus\ProductFeed\Model\Feed;

/** One writer per run, picked by the feed's format. */
class WriterProvider
{
    public function __construct(
        private readonly XmlWriterFactory $xml,
        private readonly CsvWriterFactory $csv
    ) {
    }

    public function create(Feed $feed): WriterInterface
    {
        return $feed->getFormat() === 'xml' ? $this->xml->create() : $this->csv->create();
    }
}
