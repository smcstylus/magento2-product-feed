<?php
/**
 * SMCstylus_ProductFeed – Calculated field save.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Controller\Adminhtml\Calculated;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\ProductFeed\Model\Calculated\Repository;
use SMCstylus\ProductFeed\Model\Rule\Condition\Combine;
use SMCstylus\ProductFeed\Model\Rule\Condition\Inventory;
use SMCstylus\ProductFeed\Model\Rule\Condition\Product;
use SMCstylus\ProductFeed\Model\Rule\RuleFactory;

/** POST: id, code, name, order[] (row keys in screen order), row[key][kind|value|modify], rule[c<key>] (the rule widget), default[...] */
class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::edit';
    public const SESSION_KEY = 'smcpf_calculated';

    public function __construct(
        Context $context,
        private readonly Repository $fields,
        private readonly RuleFactory $ruleFactory,
        private readonly DataPersistorInterface $persistor
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $post = (array)$this->getRequest()->getPostValue();
        $id = (int)($post['id'] ?? 0);
        $redirect = $this->resultRedirectFactory->create();
        try {
            $rules = ['rules' => [], 'default' => $this->value((array)($post['default'] ?? []))];
            foreach ((array)($post['order'] ?? []) as $key) {
                $key = (string)$key;
                if (!preg_match('/^[0-9]+$/', $key)) {
                    continue;
                }
                $rules['rules'][] = [
                    'conditions' => $this->tree((array)($post['rule']['c' . $key] ?? [])),
                    'value' => $this->value((array)($post['row'][$key] ?? [])) ?? [],
                ];
            }
            $saved = $this->fields->save($id ?: null, (string)($post['code'] ?? ''), (string)($post['name'] ?? ''), $rules);
            $this->persistor->clear(self::SESSION_KEY);
            $this->messageManager->addSuccessMessage(__('Saved "%1".', trim((string)($post['name'] ?? ''))));
            return $redirect->setPath('*/*/index');
        } catch (LocalizedException $e) {
            unset($post['form_key']);
            $this->persistor->set(self::SESSION_KEY, $post);
            $this->messageManager->addErrorMessage($e->getMessage());
        }
        return $id ? $redirect->setPath('*/*/edit', ['id' => $id]) : $redirect->setPath('*/*/edit');
    }

    /** The widget posts a flat map "1", "1--1", ...; unknown classes are refused before anything is built from them. */
    private function tree(array $flat): array
    {
        foreach ($flat as $node) {
            if (!is_array($node) || !in_array(Repository::canonicalType((string)($node['type'] ?? Combine::class)), [Combine::class, Product::class, Inventory::class], true)) {
                throw new LocalizedException(__('A rule contains a condition this module does not know.'));
            }
        }
        if (!$flat) {
            return [];
        }
        foreach ($flat as $k => $node) {
            isset($node['type']) && $flat[$k]['type'] = Repository::canonicalType((string)$node['type']);
        }
        $rule = $this->ruleFactory->create();
        $rule->loadPost(['conditions' => $flat]);
        $array = $rule->getConditions()->asArray();
        return empty($array['conditions']) ? [] : $array;
    }

    private function value(array $v): ?array
    {
        $kind = (string)($v['kind'] ?? '');
        $text = (string)($v['value'] ?? '');
        return $kind === '' ? null : ['kind' => $kind, 'text' => $text, 'code' => $text, 'modify' => (string)($v['modify'] ?? '')];
    }
}
