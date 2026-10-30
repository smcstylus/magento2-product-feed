<?php
/**
 * SMCstylus_ProductFeed – Feed editor publish anyway.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Controller\Adminhtml\Feed;

class PublishAnyway extends AbstractEditorAction
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::manage';

    protected function tab(): string
    {
        return 'activity';
    }

    protected function apply(int $id): string
    {
        $r = $this->actions->publishAnyway($id, (string)$this->getRequest()->getPost('confirm') === '1');
        if ($r->status !== 'published') {
            throw new \RuntimeException((string)__('Not published (%1): %2', $r->status, $r->message));
        }
        return (string)__('Published anyway: %1 products, %2 left out.', $r->products, $r->skipped);
    }
}
