<?php
/**
 * SMCstylus_ProductFeed – Wizard save.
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
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductFeed\Model\Wizard\Creator;
use SMCstylus\ProductFeed\Model\Wizard\InvalidInput;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::edit';

    public function __construct(
        Context $context,
        private readonly Creator $creator,
        private readonly LoggerManager $loggerManager
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $redirect = $this->resultRedirectFactory->create();
        try {
            $user = $this->_auth->getUser();
            $this->creator->create($this->getRequest()->getPostValue(), $user ? (string)$user->getUserName() : 'admin');
            $this->messageManager->addSuccessMessage(__('Feed created - generating within a minute.'));
            return $redirect->setPath('smcproductfeed/feed/index');
        } catch (LocalizedException $e) {
            // back to the wizard with what was typed; the message goes to the field it is about
            $field = $e instanceof InvalidInput ? $e->field : '';
            $this->_session->setSmcpfWizard([
                'post' => array_diff_key((array)$this->getRequest()->getPostValue(), ['form_key' => 1]),
                'error' => $field !== '' ? ['field' => $field, 'message' => $e->getMessage()] : null,
            ]);
            $field === '' && $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->loggerManager->getForModule('SMCstylus_ProductFeed')->error('Wizard save failed: ' . $e->getMessage());
            $this->messageManager->addErrorMessage(__('The feed could not be created. See the log for details.'));
        }
        return $redirect->setPath('*/*/');
    }
}
