<?php
/**
 * SMCstylus_ProductFeed – Feed editor field preview.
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
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductFeed\Model\Editor\FieldPreviewer;

class FieldPreview extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::edit';

    public function __construct(
        Context $context,
        private readonly FieldPreviewer $previewer,
        private readonly JsonFactory $json,
        private readonly LoggerManager $loggerManager
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        try {
            $data = $this->previewer->preview(
                (int)$this->getRequest()->getParam('id'),
                (array)$this->getRequest()->getPostValue(),
                (string)$this->getRequest()->getPost('sku', '')
            );
        } catch (LocalizedException $e) {
            $data = ['error' => $e->getMessage(), 'rows' => []];
        } catch (\Throwable $e) {
            $this->loggerManager->getForModule('SMCstylus_ProductFeed')->error('Field preview failed: ' . $e->getMessage());
            $data = ['error' => (string)__('The example could not be built. See the log for details.'), 'rows' => []];
        }
        return $this->json->create()->setData($data);
    }
}
