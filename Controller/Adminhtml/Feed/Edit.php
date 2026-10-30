<?php
/**
 * SMCstylus_ProductFeed – Feed editor page.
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
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Result\PageFactory;
use SMCstylus\ProductFeed\Model\FeedRepository;

class Edit extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::view';

    public function __construct(Context $context, private readonly PageFactory $pages, private readonly FeedRepository $feeds)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        try {
            $feed = $this->feeds->get((int)$this->getRequest()->getParam('id'));
        } catch (NoSuchEntityException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            return $this->resultRedirectFactory->create()->setPath('*/*/');
        }
        $page = $this->pages->create();
        $page->setActiveMenu('SMCstylus_ProductFeed::feeds');
        $page->getConfig()->getTitle()->prepend($feed->getName());
        return $page;
    }
}
