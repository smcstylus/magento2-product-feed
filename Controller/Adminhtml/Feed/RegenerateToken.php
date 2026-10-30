<?php
/**
 * SMCstylus_ProductFeed – Feed editor regenerate token.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Controller\Adminhtml\Feed;

class RegenerateToken extends AbstractEditorAction
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::manage';

    protected function apply(int $id): string
    {
        $this->actions->regenerateToken($id);
        return (string)__('New download link created. The old link no longer works; give the new one to the channel.');
    }
}
