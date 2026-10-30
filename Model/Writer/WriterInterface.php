<?php
/**
 * SMCstylus_ProductFeed – Writer contract.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Writer;

use SMCstylus\ProductFeed\Model\Feed;

interface WriterInterface
{
    public function open(string $path, Feed $feed): void;

    /** @param array $resolvedRow as built by RowBuilder: [['def' => Definition, 'value' => string|array], ...] */
    public function write(array $resolvedRow): void;

    /** Finishes the file (XML footer) and closes the handle. Call only on success. */
    public function close(): void;

    /**
     * Closes the handle WITHOUT finishing the file. Callers write to a temp path, call close() only on success
     * and abort() in a finally block otherwise, then discard the temp file.
     */
    public function abort(): void;

    /** Rows written so far. */
    public function count(): int;
}
