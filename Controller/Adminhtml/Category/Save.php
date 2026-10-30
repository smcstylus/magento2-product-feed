<?php
/**
 * SMCstylus_ProductFeed – Categories Mapping save.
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
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductFeed\Model\CategoryMap;
use SMCstylus\ProductFeed\Model\FeedRepository;

/** Writes the rows the page marked as changed; the form key is checked by the backend action. */
class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::edit';

    public function __construct(
        Context $context,
        private readonly CategoryMap $map,
        private readonly FeedRepository $feeds,
        private readonly LoggerManager $loggerManager
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $r = $this->getRequest();
        $feed = max(0, (int)$r->getParam('feed'));
        $back = ['store' => (int)$r->getParam('store'), 'feed' => $feed, 'locale' => (string)$r->getParam('locale')];
        $rows = [];
        foreach ((array)$r->getPost('rows', []) as $cid => $v) {
            is_array($v) && $rows[(int)$cid] = ['path' => (string)($v['path'] ?? ''), 'id' => (string)($v['id'] ?? ''), 'skip' => !empty($v['skip'])];
        }
        try {
            if ($feed) {
                try {
                    $this->feeds->get($feed);
                } catch (\Throwable) {
                    $back['feed'] = 0;
                    throw new LocalizedException(__('This feed does not exist any more. Nothing was saved.'));
                }
            }
            $n = $this->map->save($feed ?: null, $rows, $back['locale'], $back['store']);
            $this->messageManager->addSuccessMessage($n ? __('%1 categories saved.', $n) : __('Nothing changed.'));
            $this->map->ignored() && $this->messageManager->addWarningMessage(__('%1 categories do not belong to this store and were ignored.', count($this->map->ignored())));
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->loggerManager->getForModule('SMCstylus_ProductFeed')->error('Category mapping save failed: ' . $e->getMessage());
            $this->messageManager->addErrorMessage(__('The mapping could not be saved. See the log for details.'));
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index', $back);
    }
}
