<?php
/**
 * SMCstylus_ProductFeed – Calculated field editor.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Controller\Adminhtml\Calculated;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\PageFactory;
use SMCstylus\ProductFeed\Model\Calculated\Repository;

class Edit extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::view';

    public function __construct(Context $context, private readonly PageFactory $pageFactory, private readonly Repository $fields)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $id = (int)$this->getRequest()->getParam('id');
        $field = $id ? $this->fields->getById($id) : null;
        if ($id && !$field) {
            $this->messageManager->addErrorMessage(__('This calculated field no longer exists.'));
            return $this->resultRedirectFactory->create()->setPath('*/*/index');
        }
        $page = $this->pageFactory->create();
        $page->setActiveMenu('SMCstylus_ProductFeed::calculated');
        $page->getConfig()->getTitle()->prepend($field ? $field['name'] : __('New Calculated Field'));
        return $page;
    }
}
