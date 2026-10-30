<?php
/**
 * SMCstylus_ProductFeed – Feed editor action base.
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
use SMCstylus\ProductFeed\Model\Editor\Actions;

/** A one-click change made from the editor; comes back to the same tab. */
abstract class AbstractEditorAction extends Action implements HttpPostActionInterface
{
    public function __construct(Context $context, protected readonly Actions $actions)
    {
        parent::__construct($context);
    }

    /** @return string success message */
    abstract protected function apply(int $id): string;

    protected function tab(): string
    {
        return 'general';
    }

    public function execute()
    {
        $id = (int)$this->getRequest()->getParam('id');
        try {
            $this->messageManager->addSuccessMessage($this->apply($id));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/edit', ['id' => $id, 'tab' => $this->tab()]);
    }
}
