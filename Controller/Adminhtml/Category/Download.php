<?php
/**
 * SMCstylus_ProductFeed – Taxonomy download.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Controller\Adminhtml\Category;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use SMCstylus\ProductFeed\Model\Taxonomy\Downloader;

class Download extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::edit';

    public function __construct(Context $context, private readonly Downloader $downloader)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $r = $this->getRequest();
        $result = $this->downloader->update();
        foreach ($result as $locale => $one) {
            $one['ok'] ? $this->messageManager->addSuccessMessage("$locale: " . $one['message'])
                : $this->messageManager->addWarningMessage("$locale: " . $one['message']);
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index', ['store' => (int)$r->getParam('store'), 'feed' => (int)$r->getParam('feed')]);
    }
}
