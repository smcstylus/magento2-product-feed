<?php
/**
 * SMCstylus_ProductFeed – "New feed" button.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Block\Adminhtml\Feed;

use Magento\Backend\Block\Widget\Button;

/** Page button that only shows for roles allowed to create feeds. */
class NewButton extends Button
{
    protected function _toHtml()
    {
        if (!$this->_authorization->isAllowed('SMCstylus_ProductFeed::edit')) {
            return '';
        }
        $this->setLabel(__('New feed'))->setClass('primary')
            ->setOnClick("setLocation('" . $this->escapeJs($this->getUrl('smcproductfeed/wizard/index')) . "')");
        return parent::_toHtml();
    }
}
