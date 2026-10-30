<?php
/**
 * SMCstylus_ProductFeed – Product selection rule.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Rule;

use Magento\Rule\Model\AbstractModel;
use SMCstylus\ProductFeed\Model\Rule\Condition\Combine;
use SMCstylus\ProductFeed\Model\Rule\Condition\CombineFactory;

class Rule extends AbstractModel
{
    public function __construct(
        \Magento\Framework\Model\Context $context,
        \Magento\Framework\Registry $registry,
        \Magento\Framework\Data\FormFactory $formFactory,
        \Magento\Framework\Stdlib\DateTime\TimezoneInterface $localeDate,
        private readonly CombineFactory $combineFactory,
        array $data = []
    ) {
        parent::__construct($context, $registry, $formFactory, $localeDate, null, null, $data);
    }

    public function getConditionsInstance()
    {
        return $this->combineFactory->create();
    }

    /** Unused: feed rules have conditions only. */
    public function getActionsInstance()
    {
        return $this->combineFactory->create();
    }

    /** @param array $tree stored rule array ({type, aggregator, value, conditions}) */
    public function loadTree(array $tree, string $prefix = 'conditions'): Combine
    {
        $c = $this->getConditionsInstance();
        $c->setRule($this)->setId('1')->setPrefix($prefix);
        $c->loadArray($tree);
        $this->setConditions($c);
        return $c;
    }
}
