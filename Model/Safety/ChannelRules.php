<?php
/**
 * SMCstylus_ProductFeed – Channel rules.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Safety;

class ChannelRules
{
    private const REQUIRED = [
        'google' => ['id', 'title', 'link', 'image_link', 'price', 'availability'],
        'meta' => ['id', 'title', 'description', 'availability', 'condition', 'price', 'link', 'image_link', 'brand'],
    ];
    private const AVAILABILITY = ['in_stock', 'out_of_stock', 'preorder', 'backorder'];

    /** @return string[] the tags (without prefix) a channel needs in every row */
    public function required(string $channel): array
    {
        return self::REQUIRED[$channel] ?? [];
    }

    /**
     * Fields a row lacks for the channel (a bad availability counts as missing), in order of the channel's list.
     *
     * @param array $row as built by RowBuilder
     * @return string[]
     */
    public function rowErrors(string $channel, array $row): array
    {
        $values = $this->flatten($row);
        $errors = [];
        foreach (self::REQUIRED[$channel] ?? [] as $name) {
            $v = trim($values[$name] ?? '');
            if ($v === '' || ($name === 'availability' && !in_array(str_replace(' ', '_', strtolower($v)), self::AVAILABILITY, true))) {
                $errors[] = $name;
            }
        }
        return $errors;
    }

    /**
     * Google: no gtin and no mpn+brand means identifier_exists=no (never a skip). XML gets the element only when it
     * is "no"; CSV needs the same columns on every row, so it always gets one.
     */
    public function withIdentifierRule(string $channel, string $format, array $row): array
    {
        if ($channel !== 'google') {
            return $row;
        }
        $v = $this->flatten($row);
        $has = trim($v['gtin'] ?? '') !== '' || (trim($v['mpn'] ?? '') !== '' && trim($v['brand'] ?? '') !== '');
        if (!$has && $this->override($row, 'no')) {
            return $row;
        }
        if (!$this->exists($row)) {
            if ($has && $format === 'xml') {
                return $row;
            }
            $row[] = ['def' => \SMCstylus\ProductFeed\Model\Field\Definition::fromArray(
                ['type' => 'static', 'tag' => 'g:identifier_exists']
            ), 'value' => $has ? 'yes' : 'no'];
        }
        return $row;
    }

    /** @return array<string, string> tag without namespace prefix => value, groups flattened */
    private function flatten(array $row): array
    {
        $out = [];
        foreach ($row as $e) {
            if ($e['def']->type === 'group') {
                $out += $this->flatten($e['value']);
            } elseif (!in_array($e['def']->type, ['raw'], true)) {
                $out[strtolower(preg_replace('/^[^:]*:/', '', $e['def']->tag))] = is_array($e['value']) ? implode(',', $e['value']) : (string)$e['value'];
            }
        }
        return $out;
    }

    private function isIdentifierTag(string $tag): bool
    {
        return strtolower(preg_replace('/^[^:]*:/', '', $tag)) === 'identifier_exists';
    }

    private function exists(array $row): bool
    {
        foreach ($row as $e) {
            if ($e['def']->type === 'group' ? $this->exists($e['value']) : $this->isIdentifierTag($e['def']->tag)) {
                return true;
            }
        }
        return false;
    }

    /** Sets an existing identifier_exists element (also inside groups) to the value. */
    private function override(array &$row, string $value): bool
    {
        $found = false;
        foreach ($row as &$e) {
            if ($e['def']->type === 'group') {
                $found = $this->override($e['value'], $value) || $found;
            } elseif ($this->isIdentifierTag($e['def']->tag)) {
                $e['value'] = $value;
                $found = true;
            }
        }
        return $found;
    }
}
