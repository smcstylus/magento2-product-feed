<?php
/**
 * SMCstylus_ProductFeed – Wizard preview.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Controller\Adminhtml\Wizard;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductFeed\Model\Wizard\Previewer;

/** First products of the draft feed as JSON; reads only, nothing is saved. */
class Preview extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::edit';

    public function __construct(
        Context $context,
        private readonly Previewer $previewer,
        private readonly JsonFactory $json,
        private readonly LoggerManager $loggerManager
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        try {
            $data = $this->previewer->preview($this->getRequest()->getPostValue());
        } catch (LocalizedException $e) {
            $data = ['error' => $e->getMessage()];
        } catch (\Throwable $e) {
            $this->loggerManager->getForModule('SMCstylus_ProductFeed')->error('Wizard preview failed: ' . $e->getMessage());
            $data = ['error' => (string)__('The preview could not be built. See the log for details.')];
        }
        return $this->json->create()->setData($data);
    }
}
