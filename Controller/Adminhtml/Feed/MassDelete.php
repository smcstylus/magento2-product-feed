<?php
/**
 * SMCstylus_ProductFeed – Delete selected feeds.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Controller\Adminhtml\Feed;

use Magento\Backend\App\Action\Context;
use SMCstylus\ProductFeed\Model\FeedRemover;
use SMCstylus\ProductFeed\Ui\DataProvider\FeedDataProvider;

class MassDelete extends AbstractMass
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::manage';

    public function __construct(Context $context, FeedDataProvider $provider, private readonly FeedRemover $remover)
    {
        parent::__construct($context, $provider);
    }

    protected function applyTo(int $id): void
    {
        $this->remover->remove($id);
    }

    protected function done(int $ok, int $failed): string
    {
        return (string)__('Deleted %1 feed(s) and their published files.', $ok);
    }
}
