<?php
/**
 * SMCstylus_ProductFeed – Generate selected feeds.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Controller\Adminhtml\Feed;

use Magento\Backend\App\Action\Context;
use SMCstylus\ProductFeed\Model\RequestQueue;
use SMCstylus\ProductFeed\Ui\DataProvider\FeedDataProvider;

class MassGenerate extends AbstractMass
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::generate';

    public function __construct(Context $context, FeedDataProvider $provider, private readonly RequestQueue $queue)
    {
        parent::__construct($context, $provider);
    }

    protected function applyTo(int $id): void
    {
        $user = $this->_auth->getUser();
        $this->queue->request($id, $user ? (string)$user->getUserName() : 'admin');
    }

    protected function done(int $ok, int $failed): string
    {
        return (string)__('Queued %1 feed(s): they run within a minute.', $ok);
    }
}
