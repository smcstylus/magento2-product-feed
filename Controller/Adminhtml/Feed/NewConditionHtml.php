<?php
/**
 * SMCstylus_ProductFeed – Feed editor rule widget.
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
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Rule\Model\Condition\AbstractCondition;
use Magento\Rule\Model\ConditionFactory;
use SMCstylus\ProductFeed\Model\Rule\Condition\Combine;
use SMCstylus\ProductFeed\Model\Rule\Condition\Inventory;
use SMCstylus\ProductFeed\Model\Rule\Condition\Product;
use SMCstylus\ProductFeed\Model\Rule\RuleFactory;

/** The HTML of one new condition row, asked by the rule widget when "+" is used. */
class NewConditionHtml extends Action implements HttpPostActionInterface, HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::edit';

    public function __construct(Context $context, private readonly ConditionFactory $conditions, private readonly RuleFactory $rules)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $types = explode('|', str_replace('-', '/', (string)$this->getRequest()->getParam('type', '')));
        $html = '';
        if (in_array($types[0], [Combine::class, Product::class, Inventory::class], true)) {
            $model = $this->conditions->create($types[0]);
            $model->setId($this->getRequest()->getParam('id'))->setType($types[0])->setRule($this->rules->create())->setPrefix(preg_match('/^[A-Za-z0-9]+$/', (string)$this->getRequest()->getParam('prefix')) ? (string)$this->getRequest()->getParam('prefix') : 'conditions');
            if (!empty($types[1])) {
                $model->setAttribute($types[1]);
            }
            $model instanceof Combine && $model->setConditions([]); // a new group has no children yet (the widget iterates them)
            if ($model instanceof AbstractCondition) {
                $form = (string)$this->getRequest()->getParam('form');
                $model->setJsFormObject(preg_match('/^[A-Za-z0-9_]+$/', $form) ? $form : '');
                $html = $model->asHtmlRecursive();
            }
        }
        $this->getResponse()->setBody($html);
    }
}
