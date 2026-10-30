<?php
/**
 * SMCstylus_ProductFeed – Field definition validation.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Field;

use SMCstylus\ProductFeed\Model\Modifier\Names;

class Schema
{
    /**
     * @param array[] $fields raw field arrays
     * @return string[] errors, empty when valid
     */
    public static function validate(array $fields, string $path = ''): array
    {
        $errors = [];
        foreach (array_values($fields) as $i => $f) {
            $at = $path . '#' . ($i + 1) . (isset($f['tag']) && $f['tag'] !== '' ? " ({$f['tag']})" : '');
            $type = $f['type'] ?? 'field';
            if (!in_array($type, Definition::TYPES, true)) {
                $errors[] = "$at: unknown type '" . (is_scalar($type) ? $type : '?') . "'";
                continue;
            }
            if ($type === 'raw') {
                if (trim((string)($f['raw'] ?? '')) === '') {
                    $errors[] = "$at: raw field has no text";
                }
                continue;
            }
            if (trim((string)($f['tag'] ?? '')) === '') {
                $errors[] = "$at: tag is empty";
            }
            if (isset($f['source']['kind']) && !in_array($f['source']['kind'], Definition::SOURCE_KINDS, true)) {
                $errors[] = "$at: unknown source kind '{$f['source']['kind']}'";
            }
            if (!in_array($f['parent'] ?? 'no', Definition::PARENT, true)) {
                $errors[] = "$at: unknown parent mode";
            }
            foreach ((array)($f['modifiers'] ?? []) as $m) {
                $name = trim(explode(':', (string)$m, 2)[0]);
                if (!in_array($name, Names::ALL, true)) {
                    $errors[] = "$at: unknown modifier '$name'";
                }
            }
            if ($type === 'group') {
                if (empty($f['children'])) {
                    $errors[] = "$at: group has no children";
                } else {
                    $errors = array_merge($errors, self::validate((array)$f['children'], $at . ' > '));
                }
            }
            if ($type === 'repeat'
                && (!in_array($f['repeat']['from'] ?? '', Definition::REPEAT_FROM, true) || (int)($f['repeat']['max'] ?? 0) < 1)
            ) {
                $errors[] = "$at: repeat needs from (gallery|list) and max >= 1";
            }
        }
        return $errors;
    }
}
