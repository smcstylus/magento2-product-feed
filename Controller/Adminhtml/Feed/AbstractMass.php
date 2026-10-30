<?php
/**
 * SMCstylus_ProductFeed – Mass action base.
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
use SMCstylus\ProductFeed\Ui\DataProvider\FeedDataProvider;

/**
 * Selected rows, or "select all" resolved through the same filters as the grid, so a hidden (unused)
 * feed is never touched by accident.
 */
abstract class AbstractMass extends Action implements HttpPostActionInterface
{
    public function __construct(Context $context, private readonly FeedDataProvider $provider)
    {
        parent::__construct($context);
    }

    abstract protected function applyTo(int $id): void;

    abstract protected function done(int $ok, int $failed): string;

    public function execute()
    {
        $ok = $failed = 0;
        foreach ($this->ids() as $id) {
            try {
                $this->applyTo($id);
                $ok++;
            } catch (\Exception $e) {
                $failed++;
                $this->messageManager->addErrorMessage($e->getMessage());
            }
        }
        if ($ok + $failed === 0) {
            $this->messageManager->addNoticeMessage(__('Nothing selected.'));
        } elseif ($ok > 0) {
            $this->messageManager->addSuccessMessage($this->done($ok, $failed));
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/');
    }

    /** @return int[] */
    private function ids(): array
    {
        $req = $this->getRequest();
        $selected = $req->getParam('selected');
        if (is_array($selected)) {
            return array_values(array_unique(array_map('intval', $selected)));
        }
        $excluded = $req->getParam('excluded');
        if ($excluded === 'false' || is_array($excluded)) {
            $filters = (array)$req->getParam('filters', []);
            return array_values(array_diff($this->provider->matchingIds($filters), array_map('intval', is_array($excluded) ? $excluded : [])));
        }
        return [];
    }
}
