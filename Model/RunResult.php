<?php
/**
 * SMCstylus_ProductFeed – Run result.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model;

class RunResult
{
    /**
     * @param string $status published|blocked|failed|skipped
     * @param array<string, int> $reasons why products were left out, by reason
     * @param string|null $uploadError why the FTP/SFTP upload failed after a publish, null when it did not
     */
    public function __construct(
        public readonly string $status,
        public readonly int $products,
        public readonly int $skipped,
        public readonly array $reasons,
        public readonly string $message,
        public readonly ?string $uploadError = null
    ) {
    }
}
