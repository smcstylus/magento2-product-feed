<?php
/**
 * SMCstylus_ProductFeed – Wizard input error.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Wizard;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;

/** A wizard value that was refused; `field` is the form field name to show the message at. */
class InvalidInput extends LocalizedException
{
    public function __construct(Phrase $phrase, public readonly string $field = '')
    {
        parent::__construct($phrase);
    }
}
