<?php
/**
 * SMCstylus_ProductFeed – Modifier names.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Modifier;

/** Names a field definition may use in its modifier chain (the part before ':'). */
class Names
{
    public const ALL = [
        'strip_tags', 'html_escape', 'lowercase', 'uppercase', 'capitalize', 'length', 'prepend', 'append',
        'replace', 'if_empty', 'if_not_empty', 'round', 'integer', 'ceil', 'floor', 'number_format', 'date',
        'price', 'to_secure_url', 'to_unsecure_url', 'trim', 'json_escape',
        // Amasty-only names, same semantics
        'google_html_escape', 'remove_widget_html', 'capitalize_each_word', 'full_if_not_empty',
    ];
}
