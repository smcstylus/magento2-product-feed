<?php
/**
 * SMCstylus_ProductFeed – Feed change base.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Controller\Adminhtml\Feed;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use SMCstylus\ProductFeed\Model\FeedRepository;

/** A single-feed change: POST only, one message, back to the list. */
abstract class AbstractChange extends Action implements HttpPostActionInterface
{
    public function __construct(Context $context, protected readonly FeedRepository $repository)
    {
        parent::__construct($context);
    }

    /** @return string success message */
    abstract protected function apply(int $id): string;

    public function execute()
    {
        $id = (int)$this->getRequest()->getParam('id');
        try {
            $this->messageManager->addSuccessMessage($this->apply($id));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }
        // the editor's buttons ask to come back to the feed
        return $this->getRequest()->getParam('back') === 'edit'
            ? $this->resultRedirectFactory->create()->setPath('*/*/edit', ['id' => $id])
            : $this->resultRedirectFactory->create()->setPath('*/*/');
    }

    protected function userName(): string
    {
        $user = $this->_auth->getUser();
        return $user ? (string)$user->getUserName() : 'admin';
    }
}
