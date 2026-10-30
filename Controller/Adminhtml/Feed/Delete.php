<?php
/**
 * SMCstylus_ProductFeed – Delete a feed.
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
use SMCstylus\ProductFeed\Model\FeedRepository;

class Delete extends AbstractChange
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::manage';

    public function __construct(Context $context, FeedRepository $repository, private readonly FeedRemover $remover)
    {
        parent::__construct($context, $repository);
    }

    protected function apply(int $id): string
    {
        $name = $this->repository->get($id)->getName();
        $this->remover->remove($id);
        return (string)__('Deleted "%1" and its published file.', $name);
    }
}
