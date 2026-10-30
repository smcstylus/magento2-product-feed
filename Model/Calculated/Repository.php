<?php
/**
 * SMCstylus_ProductFeed – Calculated fields storage.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Calculated;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\ProductFeed\Model\Rule\Condition\Combine;
use SMCstylus\ProductFeed\Model\Rule\Condition\Inventory;
use SMCstylus\ProductFeed\Model\Rule\Condition\Product;

/**
 * Calculated fields: a code, a name and {rules: [{conditions: rule tree, value}], default: value|null}.
 * A value is {kind: static, text} | {kind: attribute, code[, modify]} | {kind: computed, code} | {kind: merged, text}.
 */
class Repository
{
    public const KINDS = ['static', 'attribute', 'computed', 'merged'];
    private const TYPES = [Combine::class, Product::class, Inventory::class];

    /** @var array<string, array>|null code => row, kept for the request */
    private ?array $cache = null;

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /** @return array<string, array{field_id: int, code: string, name: string, rules: array}> */
    public function all(): array
    {
        if ($this->cache === null) {
            $this->cache = [];
            $db = $this->resource->getConnection();
            foreach ($db->fetchAll('SELECT field_id, code, name, rules FROM ' . $this->table() . ' ORDER BY name, code') as $r) {
                $rules = json_decode((string)$r['rules'], true);
                $this->cache[(string)$r['code']] = [
                    'field_id' => (int)$r['field_id'], 'code' => (string)$r['code'], 'name' => (string)$r['name'],
                    'rules' => ['rules' => (array)($rules['rules'] ?? []), 'default' => $rules['default'] ?? null],
                ];
            }
        }
        return $this->cache;
    }

    public function get(string $code): ?array
    {
        return $this->all()[$code] ?? null;
    }

    public function getById(int $id): ?array
    {
        foreach ($this->all() as $row) {
            if ($row['field_id'] === $id) {
                return $row;
            }
        }
        return null;
    }

    /**
     * @param array{rules: array, default: ?array} $rules
     * @throws LocalizedException
     */
    public function save(?int $id, string $code, string $name, array $rules): int
    {
        $code = trim($code);
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 255) {
            throw new LocalizedException(__('Enter a name (up to 255 characters).'));
        }
        $existing = $id ? $this->getById($id) : null;
        if ($id && !$existing) {
            throw new LocalizedException(__('This calculated field no longer exists.'));
        }
        if ($existing) {
            // feeds point at the code, so it cannot change
            $code = $existing['code'];
        } elseif (!preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $code)) {
            throw new LocalizedException(__('The code takes letters, digits, "_", "." and "-" (up to 64).'));
        } elseif ($this->get($code)) {
            throw new LocalizedException(__('A calculated field with the code "%1" exists already.', $code));
        }
        $clean = ['rules' => [], 'default' => $this->value($rules['default'] ?? null, true)];
        foreach (array_values((array)($rules['rules'] ?? [])) as $n => $r) {
            $tree = $this->cleanTree((array)($r['conditions'] ?? []));
            $clean['rules'][] = ['conditions' => $tree, 'value' => $this->value($r['value'] ?? null, false, $n + 1)];
        }
        $db = $this->resource->getConnection();
        $data = ['code' => $code, 'name' => $name, 'rules' => json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
        if ($existing) {
            $db->update($this->table(), $data, ['field_id = ?' => $id]);
        } else {
            $db->insert($this->table(), $data);
            $id = (int)$db->lastInsertId($this->table());
        }
        $this->cache = null;
        return (int)$id;
    }

    public function delete(int $id): void
    {
        $this->resource->getConnection()->delete($this->table(), ['field_id = ?' => $id]);
        $this->cache = null;
    }

    /** @return string[] product attribute codes the given fields read in their conditions and values */
    public function usedAttributes(array $codes): array
    {
        $out = [];
        $walk = function (array $n) use (&$walk, &$out): void {
            if (($n['type'] ?? '') === Product::class && is_string($n['attribute'] ?? null)) {
                $out[] = $n['attribute'];
            }
            foreach ((array)($n['conditions'] ?? []) as $child) {
                is_array($child) && $walk($child);
            }
        };
        $value = function (?array $v) use (&$out): void {
            if ($v === null) {
                return;
            }
            if ($v['kind'] === 'attribute') {
                array_push($out, ...array_map('trim', explode('|', $v['code'])));
            } elseif ($v['kind'] === 'merged') {
                preg_match_all('/\{([^{}:]+)\}/', $v['text'], $m);
                // a placeholder may list fallbacks: {a|b}
                foreach ($m[1] as $ph) {
                    array_push($out, ...array_map('trim', explode('|', $ph)));
                }
            }
        };
        foreach (array_unique($codes) as $code) {
            $def = $this->get((string)$code);
            foreach ((array)($def['rules']['rules'] ?? []) as $r) {
                $walk((array)$r['conditions']);
                $value($r['value']);
            }
            $value($def['rules']['default'] ?? null);
        }
        return array_values(array_unique($out));
    }

    /** The rule widget posts the class it was built from, which with plugins is the generated "\Interceptor" subclass. */
    public static function canonicalType(string $type): string
    {
        return (string)preg_replace('/\\\\Interceptor$/', '', $type);
    }

    /**
     * @throws LocalizedException
     * @return array the tree with plain class names
     */
    private function cleanTree(array $n): array
    {
        if ($n === []) {
            return [];
        }
        $n['type'] = self::canonicalType((string)($n['type'] ?? ''));
        if (!in_array($n['type'], self::TYPES, true)) {
            throw new LocalizedException(__('A rule contains a condition this module does not know.'));
        }
        if (isset($n['conditions'])) {
            $n['conditions'] = array_map(fn($child) => $this->cleanTree((array)$child), (array)$n['conditions']);
        }
        return $n;
    }

    /** @throws LocalizedException */
    private function value(mixed $v, bool $optional, int $rule = 0): ?array
    {
        $v = is_array($v) ? $v : [];
        $kind = (string)($v['kind'] ?? '');
        if ($optional && $kind === '') {
            return null;
        }
        if (!in_array($kind, self::KINDS, true)) {
            throw new LocalizedException($rule ? __('Rule %1: choose what the value is.', $rule) : __('Choose what the default value is.'));
        }
        if ($kind === 'static' || $kind === 'merged') {
            return ['kind' => $kind, 'text' => (string)($v['text'] ?? '')];
        }
        $code = trim((string)($v['code'] ?? ''));
        if ($code === '' || !preg_match('/^[A-Za-z0-9_.|-]+$/', $code)) {
            throw new LocalizedException($rule ? __('Rule %1: enter the attribute or computed code.', $rule) : __('Enter the attribute or computed code of the default value.'));
        }
        $out = ['kind' => $kind, 'code' => $code];
        $modify = trim((string)($v['modify'] ?? ''));
        if ($kind === 'attribute' && $modify !== '') {
            $out['modify'] = $modify;
        }
        return $out;
    }

    private function table(): string
    {
        return $this->resource->getTableName('smcstylus_product_feed_calculated');
    }
}
