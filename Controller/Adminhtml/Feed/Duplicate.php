<?php
/**
 * SMCstylus_ProductFeed – Duplicate a feed.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Controller\Adminhtml\Feed;

class Duplicate extends AbstractChange
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::edit';

    protected function apply(int $id): string
    {
        $copy = $this->repository->duplicate($id);
        return (string)__('Created "%1". It is Manual and disabled until you enable it.', $copy->getName());
    }
}
