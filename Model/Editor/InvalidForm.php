<?php
/**
 * SMCstylus_ProductFeed – Editor form error.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Editor;

use Magento\Framework\Exception\LocalizedException;

/** Editor values that were refused: field key => message (the fields key holds a list of messages). */
class InvalidForm extends LocalizedException
{
    /** @param array<string, string|string[]> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(__('Some values need your attention. Nothing was saved.'));
    }
}
