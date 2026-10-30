<?php
/**
 * SMCstylus_ProductFeed – Feed editor test connection.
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
use Magento\Framework\Controller\Result\JsonFactory;
use SMCstylus\ProductFeed\Model\Editor\Actions;

/** Connects and logs in with the values typed in the FTP tab; nothing is uploaded or saved. */
class TestConnection extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::edit';

    public function __construct(Context $context, private readonly Actions $actions, private readonly JsonFactory $json)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        try {
            $message = $this->actions->testConnection(
                (int)$this->getRequest()->getParam('id'),
                (array)($this->getRequest()->getPost('feed')['delivery'] ?? []),
                $this->_authorization->isAllowed('SMCstylus_ProductFeed::manage')
            );
            return $this->json->create()->setData(['ok' => true, 'message' => $message]);
        } catch (\Throwable $e) {
            return $this->json->create()->setData(['ok' => false, 'message' => $e->getMessage()]);
        }
    }
}
