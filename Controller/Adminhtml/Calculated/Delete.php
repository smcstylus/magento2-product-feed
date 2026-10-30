<?php
/**
 * SMCstylus_ProductFeed – Calculated field delete.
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
use Magento\Framework\App\Action\HttpPostActionInterface;
use SMCstylus\ProductFeed\Model\Calculated\Repository;

class Delete extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::edit';

    public function __construct(Context $context, private readonly Repository $fields)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $field = $this->fields->getById((int)$this->getRequest()->getParam('id'));
        if ($field) {
            $this->fields->delete($field['field_id']);
            $this->messageManager->addSuccessMessage(__('Deleted "%1".', $field['name']));
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
