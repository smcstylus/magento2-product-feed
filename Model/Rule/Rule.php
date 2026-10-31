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

use Magento\Framework\Exception\LocalizedException;
use Magento\Rule\Model\AbstractModel;
use SMCstylus\ProductFeed\Model\Calculated\Repository;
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

    /**
     * The widget's flat map ("1", "1--1", ...). Magento copies every other key of a node into the tree, so a node with its
     * own "conditions" key, an unknown class or a too deep path is refused here, before any class is instantiated.
     *
     * @throws LocalizedException
     */
    public function loadPost(array $data)
    {
        foreach ((array)($data['conditions'] ?? []) as $id => $node) {
            $type = is_array($node) && isset($node['type']) ? Repository::canonicalType((string)$node['type']) : null;
            if (!is_array($node) || isset($node['conditions'])
                || ($type === null ? (string)$id !== '1' : !in_array($type, Combine::ALLOWED, true))
                || substr_count((string)$id, '--') > Combine::MAX_DEPTH
            ) {
                throw new LocalizedException(__('The rule contains a condition this module does not know.'));
            }
        }
        parent::loadPost($data);
        if ($this->getConditions()->isInvalid()) {
            throw new LocalizedException(__('The rule contains a condition this module does not know.'));
        }
        return $this;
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
