<?php
/**
 * SMCstylus_ProductFeed – Calculated field editor.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Block\Adminhtml\Calculated;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\App\Request\DataPersistorInterface;
use SMCstylus\ProductFeed\Controller\Adminhtml\Calculated\Save;
use SMCstylus\ProductFeed\Model\Calculated\Repository;
use SMCstylus\ProductFeed\Model\Editor\SourceCatalog;
use SMCstylus\ProductFeed\Model\Rule\Condition\Combine;
use SMCstylus\ProductFeed\Model\Rule\RuleFactory;

class Edit extends Template
{
    public const BLANK = 'ZZKEYZZ';

    /** @var array|null the refused post, shown again */
    private ?array $restored = null;

    public function __construct(
        Context $context,
        private readonly Repository $fields,
        private readonly RuleFactory $ruleFactory,
        private readonly SourceCatalog $catalog,
        private readonly DataPersistorInterface $persistor,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function fieldId(): int
    {
        return (int)$this->getRequest()->getParam('id');
    }

    /** @return array{code: string, name: string, rows: array<int, array{conditions: array, value: array}>, default: ?array} */
    public function state(): array
    {
        if ($this->restored === null) {
            $this->restored = (array)$this->persistor->get(Save::SESSION_KEY);
            $this->persistor->clear(Save::SESSION_KEY);
        }
        $r = $this->restored;
        if ($r && (int)($r['id'] ?? 0) === $this->fieldId()) {
            $rows = [];
            foreach ((array)($r['order'] ?? []) as $key) {
                $v = (array)($r['row'][$key] ?? []);
                $rows[] = ['conditions' => $this->postedTree((array)($r['rule']['c' . $key] ?? [])), 'value' => $this->asValue($v)];
            }
            return ['code' => (string)($r['code'] ?? ''), 'name' => (string)($r['name'] ?? ''), 'rows' => $rows,
                'default' => $this->asValue((array)($r['default'] ?? [])) ?: null];
        }
        $f = $this->fieldId() ? $this->fields->getById($this->fieldId()) : null;
        return ['code' => $f['code'] ?? '', 'name' => $f['name'] ?? '', 'rows' => $f['rules']['rules'] ?? [], 'default' => $f['rules']['default'] ?? null];
    }

    /** @return array{kind: string, value: string, modify: string} the form shape of a stored value */
    public function formValue(?array $v): array
    {
        $v = (array)$v;
        $kind = (string)($v['kind'] ?? '');
        return ['kind' => $kind, 'value' => (string)($kind === 'static' || $kind === 'merged' ? ($v['text'] ?? '') : ($v['code'] ?? '')), 'modify' => (string)($v['modify'] ?? '')];
    }

    private function asValue(array $post): array
    {
        $kind = (string)($post['kind'] ?? '');
        return $kind === '' ? [] : ['kind' => $kind, 'text' => (string)($post['value'] ?? ''), 'code' => (string)($post['value'] ?? ''), 'modify' => (string)($post['modify'] ?? '')];
    }

    private function postedTree(array $flat): array
    {
        if (!$flat) {
            return [];
        }
        try {
            $rule = $this->ruleFactory->create();
            $rule->loadPost(['conditions' => $flat]);
            return $rule->getConditions()->asArray();
        } catch (\Magento\Framework\Exception\LocalizedException $e) {
            return []; // a refused tree is not shown again
        }
    }

    /** The rule widget for one rule row; ids and names carry the row key as prefix so several widgets share the page. */
    public function conditionsHtml(string $key, array $tree): string
    {
        $prefix = 'c' . $key;
        $set = 'smcpf_calc_' . $prefix;
        $c = $this->ruleFactory->create()->loadTree($tree ?: ['type' => Combine::class, 'aggregator' => 'all', 'value' => '1'], $prefix);
        $c->getConditions() === null && $c->setConditions([]);
        $c->setJsFormObject($set);
        $url = $this->getUrl('smcproductfeed/feed/newConditionHtml', ['form' => $set, 'prefix' => $prefix]);
        return '<div class="rule-tree"><fieldset class="fieldset" id="' . $this->escapeHtmlAttr($set) . '" data-smcpf-rule data-url="'
            . $this->escapeHtmlAttr($url) . '"><div class="rule-tree-wrapper">' . $c->asHtmlRecursive() . '</div></fieldset></div>';
    }

    public function rowHtml(string $key, array $tree, ?array $value, int $n): string
    {
        return $this->getLayout()->createBlock(Template::class)
            ->setTemplate('SMCstylus_ProductFeed::calculated/rule-row.phtml')
            ->setData(['editor' => $this, 'key' => $key, 'tree' => $tree, 'value' => $value, 'n' => $n])->toHtml();
    }

    /** @return array{attribute: array, computed: array} */
    public function sources(): array
    {
        return array_intersect_key($this->catalog->all(), ['attribute' => 1, 'computed' => 1]);
    }

    public function canEdit(): bool
    {
        return $this->_authorization->isAllowed('SMCstylus_ProductFeed::edit');
    }

    public function url(string $action, array $params = []): string
    {
        return $this->getUrl('smcproductfeed/calculated/' . $action, $params);
    }
}
