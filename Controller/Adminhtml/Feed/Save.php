<?php
/**
 * SMCstylus_ProductFeed – Feed editor save.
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
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductFeed\Model\Editor\FormSaver;
use SMCstylus\ProductFeed\Model\Editor\InvalidForm;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::edit';

    public function __construct(Context $context, private readonly FormSaver $saver, private readonly LoggerManager $loggerManager)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $id = (int)$this->getRequest()->getParam('id');
        $post = (array)$this->getRequest()->getPostValue();
        $redirect = $this->resultRedirectFactory->create();
        $tab = in_array($post['tab'] ?? '', FormSaver::TABS, true) ? $post['tab'] : 'general';
        try {
            $feed = $this->saver->save($id, $post, $this->_authorization->isAllowed('SMCstylus_ProductFeed::manage'));
            $this->messageManager->addSuccessMessage(__('Saved "%1".', $feed->getName()));
        } catch (InvalidForm $e) {
            // back to the editor with everything typed; the password is not kept in the session
            unset($post['form_key'], $post['feed']['delivery']['password']);
            $this->_session->setSmcpfEditor(['id' => $id, 'post' => $post, 'errors' => $e->errors]);
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->loggerManager->getForModule('SMCstylus_ProductFeed')->error('Editor save failed: ' . $e->getMessage());
            $this->messageManager->addErrorMessage(__('The feed could not be saved. See the log for details.'));
        }
        return $redirect->setPath('*/*/edit', ['id' => $id, 'tab' => $tab]);
    }
}
