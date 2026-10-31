<?php
/**
 * SMCstylus_ProductFeed – Calculated field evaluator.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Calculated;

use SMCstylus\ProductFeed\Model\Feed;
use SMCstylus\ProductFeed\Model\Product\Row;
use SMCstylus\ProductFeed\Model\Rule\Condition\Combine;
use SMCstylus\ProductFeed\Model\Rule\RuleFactory;
use SMCstylus\ProductFeed\Model\Source\AttributeSource;
use SMCstylus\ProductFeed\Model\Source\ComputedSource;

/** First rule whose conditions the row's product meets gives the value; else the default. Reads the loaded Row only. */
class Evaluator implements CalculatedValueInterface
{
    /** @var array<string, Combine|null> "code:rule#:hash" => compiled conditions, null = none (always true) */
    private array $trees = [];

    public function __construct(
        private readonly Repository $fields,
        private readonly RuleFactory $rules,
        private readonly AttributeSource $attributes,
        private readonly ComputedSource $computed
    ) {
    }

    public function value(Row $row, string $code, ?Feed $feed = null): string
    {
        $def = $this->fields->get($code);
        if ($def === null) {
            return '';
        }
        foreach ($def['rules']['rules'] as $n => $rule) {
            $tree = $this->tree($code . ':' . $n, (array)$rule['conditions']);
            if ($tree === null || $tree->validate($row->product)) {
                return $this->resolve($row, (array)$rule['value'], $feed);
            }
        }
        $default = $def['rules']['default'];
        return is_array($default) ? $this->resolve($row, $default, $feed) : '';
    }

    private function tree(string $key, array $array): ?Combine
    {
        $key .= ':' . md5(json_encode($array));
        if (!array_key_exists($key, $this->trees)) {
            $tree = empty($array['conditions']) ? null : $this->rules->create()->loadTree($array);
            if ($tree?->isInvalid()) {
                throw new \Magento\Framework\Exception\LocalizedException(__('A rule contains a condition this module does not know.'));
            }
            $this->trees[$key] = $tree;
        }
        return $this->trees[$key];
    }

    private function resolve(Row $row, array $v, ?Feed $feed): string
    {
        return match ($v['kind'] ?? '') {
            'static' => (string)$v['text'],
            'attribute' => $this->modify($this->attribute($row, (string)$v['code']), (string)($v['modify'] ?? '')),
            'computed' => $feed ? $this->computed->value($row, (string)$v['code'], $feed) : '',
            'merged' => (string)preg_replace_callback('/\{([^{}]+)\}/', fn(array $m) => str_starts_with($m[1], 'computed:')
                ? ($feed ? $this->computed->value($row, substr($m[1], 9), $feed) : '') : $this->attribute($row, $m[1]), (string)$v['text']),
            default => '',
        };
    }

    /** "a|b": the first attribute with a value, as everywhere else. */
    private function attribute(Row $row, string $code): string
    {
        foreach (explode('|', $code) as $one) {
            if (($v = $this->attributes->value($row, trim($one))) !== '') {
                return $v;
            }
        }
        return '';
    }

    /** "+5", "-2.5", "+10%", "-10%" on a numeric value; anything else leaves it alone (as Amasty does). */
    private function modify(string $value, string $modify): string
    {
        if ($value === '' || !is_numeric($value) || !preg_match('/^([+-])\s*(\d+(?:[.,]\d+)?)\s*(%?)$/', $modify, $m)) {
            return $value;
        }
        $by = (float)str_replace(',', '.', $m[2]);
        $by = $m[3] === '%' ? (float)$value * $by / 100 : $by;
        return (string)round((float)$value + ($m[1] === '-' ? -$by : $by), 2);
    }
}
