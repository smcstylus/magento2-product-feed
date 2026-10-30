<?php
/**
 * SMCstylus_ProductFeed – Switch manual / automatic.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Controller\Adminhtml\Feed;

class ToggleMode extends AbstractChange
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::edit';

    protected function apply(int $id): string
    {
        $feed = $this->repository->get($id);
        $feed->setData('mode', $feed->getMode() === 'auto' ? 'manual' : 'auto');
        $this->repository->save($feed);
        return $feed->getMode() === 'auto'
            ? (string)__('"%1" is now Automatic.', $feed->getName())
            : (string)__('"%1" is now Manual.', $feed->getName());
    }
}
