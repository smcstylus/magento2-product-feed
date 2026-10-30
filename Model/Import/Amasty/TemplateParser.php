<?php
/**
 * SMCstylus_ProductFeed – Amasty template parser.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Import\Amasty;

use SMCstylus\ProductFeed\Model\Field\Definition;
use SMCstylus\ProductFeed\Model\Modifier\Names;

/**
 * Amasty XML content ({attribute="group|code" format parent optional modify} inside tags) and CSV field rows
 * to field definitions. Whatever cannot be mapped 1:1 is listed in notes(), never dropped silently.
 */
class TemplateParser
{
    public const GOOGLE_AVAILABILITY = ['in_stock', 'out_of_stock', 'preorder', 'backorder'];

    /** Amasty "product|X" codes that are not product attributes. */
    private const PRODUCT_ALIASES = [
        'qty' => ['computed', 'qty'], 'is_in_stock' => ['computed', 'stock_status'], 'product_id' => ['attribute', 'entity_id'],
    ];

    /** @var array<int, array{0: string, 1: string}> kind (adapted|none|correct) and text */
    private array $notes = [];

    /** @var string[] codes of mapped_category sets the last parse used */
    private array $categorySets = [];

    /** @return array<int, array{0: string, 1: string}> */
    public function notes(): array
    {
        return $this->notes;
    }

    /** @return string[] */
    public function categorySets(): array
    {
        return array_values(array_unique($this->categorySets));
    }

    /** @return Definition[] */
    public function parse(string $xmlContent, string $dateFormat = 'Y-m-d'): array
    {
        $this->notes = [];
        $this->categorySets = [];
        return array_map([Definition::class, 'fromArray'], $this->nodes($xmlContent, $dateFormat)[0]);
    }

    /**
     * @param array[] $rows Amasty csv_field rows: header, attribute | static_text, format, parent, modify[]
     * @return Definition[]
     */
    public function parseCsv(array $rows, string $dateFormat = 'Y-m-d'): array
    {
        $this->notes = [];
        $this->categorySets = [];
        $out = [];
        $n = 0;
        foreach ($rows as $r) {
            $n++;
            $tag = (string)($r['header'] ?? '');
            if ($tag === '') {
                $tag = 'column_' . $n;
                $this->note('adapted', "column $n has no header; named $tag");
            }
            if (!empty($r['static_text'])) {
                $out[] = $this->field('static', $tag, ['kind' => 'static', 'code' => (string)$r['static_text']]);
                continue;
            }
            if (empty($r['attribute'])) {
                $out[] = $this->field('static', $tag, ['kind' => 'static', 'code' => '']);
                continue;
            }
            $mods = [];
            foreach (array_values((array)($r['modify'] ?? [])) as $m) {
                if (($m['modify'] ?? '') === '') {
                    continue;
                }
                $arg0 = (string)($m['arg0'] ?? '');
                $arg1 = (string)($m['arg1'] ?? '');
                $mods[] = $this->modifierSpec((string)$m['modify'], $arg0, $arg1, $tag);
            }
            $out[] = $this->placeholderField(
                'field', $tag, (string)$r['attribute'], (string)($r['format'] ?? 'as_is'), (string)($r['parent'] ?? 'no'),
                false, array_values(array_filter($mods)), '', '', false, $dateFormat
            );
        }
        return array_map([Definition::class, 'fromArray'], $out);
    }

    /** @return array{0: string, 1: string}|null kind and code, null when Amasty's attribute has no equivalent here */
    public function mapAttribute(string $attribute, string $where = ''): ?array
    {
        [$group, $code] = array_pad(explode('|', $attribute, 2), 2, '');
        $same = static fn(string $kind, string $c): array => [$kind, $c];
        $map = match ($group) {
            'basic' => match ($code) {
                'sku', 'created_at', 'updated_at' => $same('attribute', $code),
                'product_type' => $same('attribute', 'type_id'),
                'product_id' => $same('attribute', 'entity_id'),
                default => null,
            },
            'product' => self::PRODUCT_ALIASES[$code] ?? ($code === '' ? null : $same('attribute', $code)),
            'inventory' => match ($code) {
                'qty' => $same('computed', 'qty'),
                'is_in_stock' => $same('computed', 'stock_status'),
                'salable_qty' => $same('computed', 'salable_qty'),
                default => null,
            },
            'price' => match ($code) {
                'price', 'final_price', 'regular_price', 'min_price', 'special_price' => $same('computed', $code),
                'max_price' => $same('computed', 'max_price'),
                'tax_price' => $same('computed', 'price'),
                'tax_final_price' => $same('computed', 'final_price'),
                'tax_min_price' => $same('computed', 'min_price'),
                default => null,
            },
            'image' => match ($code) {
                'thumbnail' => $same('computed', 'image_thumbnail'),
                'image' => $same('computed', 'image_base'),
                'small_image' => $same('computed', 'image_small'),
                default => null,
            },
            'gallery' => preg_match('/^image_([1-9]|10)$/', $code, $m) ? $same('computed', 'gallery_all_' . $m[1]) : null,
            'url' => match ($code) {
                'short' => $same('computed', 'url_short'),
                'with_category' => $same('computed', 'url_category'),
                'configurable' => $same('computed', 'url_variant'),
                default => null,
            },
            'category' => $code === 'category' ? $same('computed', 'category_deepest') : null,
            'category_path' => $code === 'category' ? $same('computed', 'category_path') : null,
            'mapped_category', 'mapped_category_path' => $this->mappedCategory($code),
            'custom_field' => $code === '' ? null : $same('calculated', $code),
            'other' => match ($code) {
                'sale_price_effective_date' => $same('computed', 'sale_price_effective_date'),
                'tax_percents' => $same('computed', 'tax_percent'),
                default => null,
            },
            default => null,
        };
        if ($map === null) {
            $this->note('none', "$attribute" . ($where !== '' ? " in $where" : '') . ' has no equivalent source; the field is written empty');
            return null;
        }
        $this->sourceNote($attribute, $map, $where);
        return $map;
    }

    private function mappedCategory(string $setCode): array
    {
        $this->categorySets[] = $setCode;
        return ['computed', 'category_mapped'];
    }

    private function sourceNote(string $attribute, array $map, string $where): void
    {
        $at = $where !== '' ? " in $where" : '';
        [$group, $code] = array_pad(explode('|', $attribute, 2), 2, '');
        $text = match (true) {
            $group === 'price' && str_starts_with($code, 'tax_') => "$attribute$at -> {$map[1]}; tax is the feed's Format setting (incl. by default), not a separate code",
            $group === 'product' && isset(self::PRODUCT_ALIASES[$code]) => "$attribute$at is not an attribute; read as {$map[0]} {$map[1]}",
            $group === 'category' => "$attribute$at -> category_deepest (name of the last category, as Amasty gives it)",
            in_array($group, ['mapped_category', 'mapped_category_path'], true) => "$attribute$at -> category_mapped; the Amasty mapping set '$code' is copied to this feed's category map",
            $group === 'custom_field' => "$attribute$at -> calculated field '$code' (imported with the calculated fields)",
            $group === 'basic' && $code === 'product_type' => "$attribute$at -> attribute type_id",
            default => null,
        };
        if ($text !== null) {
            $this->note('adapted', $text);
        }
    }

    /**
     * @return array{0: array[], 1: bool} field arrays and whether text outside tags was met
     */
    private function nodes(string $s, string $dateFormat): array
    {
        $out = [];
        $mixed = false;
        $pos = 0;
        $len = strlen($s);
        while (true) {
            while ($pos < $len && ctype_space($s[$pos])) {
                $pos++;
            }
            if ($pos >= $len) {
                break;
            }
            if (!preg_match('#\G<([A-Za-z_][\w.:-]*)((?:\s[^<>]*?)?)(/?)>#', $s, $m, 0, $pos)) {
                $mixed = true;
                [$text, $pos] = $this->strayText($s, $pos);
                $out[] = ['type' => 'raw', 'raw' => $text];
                $this->placeholderNote($text, 'text outside tags');
                continue;
            }
            [$open, $name, $attrs, $self] = $m;
            $start = $pos;
            $pos += strlen($open);
            if ($self === '/') {
                $inner = '';
                $whole = $open;
            } else {
                $end = $this->closeOffset($s, $name, $pos);
                if ($end === null) {
                    $mixed = true;
                    $text = substr($s, $start);
                    $out[] = ['type' => 'raw', 'raw' => $text];
                    $this->placeholderNote($text, "unclosed <$name>");
                    break;
                }
                $inner = substr($s, $pos, $end[0] - $pos);
                $whole = substr($s, $start, $end[1] - $start);
                $pos = $end[1];
            }
            $out[] = $this->element($name, trim($attrs), $inner, $whole, $self === '/', $dateFormat);
        }
        return [$out, $mixed];
    }

    private function element(string $tag, string $attrs, string $inner, string $whole, bool $self, string $dateFormat): array
    {
        if ($attrs !== '') {
            $this->placeholderNote($whole, "<$tag $attrs>");
            return ['type' => 'raw', 'raw' => $whole];
        }
        if (str_contains($inner, '<')) {
            [$children, $mixed] = $this->nodes($inner, $dateFormat);
            if ($mixed || !$children) {
                $this->placeholderNote($whole, "<$tag> with mixed content");
                return ['type' => 'raw', 'raw' => $whole];
            }
            return ['type' => 'group', 'tag' => $tag, 'children' => $children];
        }
        $ph = $this->placeholders($inner);
        $found = count($ph);
        if ($found === 0) {
            $value = $this->decode($inner);
            $this->staticNote($tag, $value);
            return $this->field('static', $tag, ['kind' => 'static', 'code' => $value]);
        }
        if ($found > 1) {
            $this->note('none', "<$tag> holds $found placeholders; kept as a raw fragment, which the engine does not resolve");
            return ['type' => 'raw', 'raw' => $whole];
        }
        $a = $ph[0]['attrs'];
        $modify = $a['modify'] ?? '';
        return $this->placeholderField(
            'field', $tag, $a['attribute'], $a['format'] ?? 'as_is', $a['parent'] ?? 'no', ($a['optional'] ?? '') === 'yes',
            $this->xmlModifiers($modify, "<$tag>"),
            $this->decode(substr($inner, 0, $ph[0]['offset'])), $this->decode(substr($inner, $ph[0]['offset'] + strlen($ph[0]['text']))),
            $modify !== '' && $modify !== '0', $dateFormat
        );
    }

    /**
     * {attribute="…" format="…" …} placeholders. Attribute values are scanned as quoted strings, so "}" and
     * text like format=" inside a value do not end or confuse the placeholder; \" is a quote inside a value.
     *
     * @return array<int, array{text: string, offset: int, attrs: array<string, string>}>
     */
    private function placeholders(string $s): array
    {
        $out = [];
        $pos = 0;
        $len = strlen($s);
        while (($at = strpos($s, '{attribute="', $pos)) !== false) {
            $i = $at + 1;
            $attrs = [];
            $closed = false;
            while (true) {
                if (!preg_match('/\G\s*([a-z_]+)="/', $s, $m, 0, $i)) {
                    if (preg_match('/\G\s*\}/', $s, $end, 0, $i)) {
                        $i += strlen($end[0]);
                        $closed = true;
                    }
                    break;
                }
                $i += strlen($m[0]);
                $v = '';
                while ($i < $len && $s[$i] !== '"') {
                    if ($s[$i] === '\\' && ($s[$i + 1] ?? '') === '"') {
                        $v .= '"';
                        $i += 2;
                        continue;
                    }
                    $v .= $s[$i++];
                }
                if ($i >= $len) {
                    break;
                }
                $i++;
                $attrs[$m[1]] = $v;
            }
            if ($closed) {
                $out[] = ['text' => substr($s, $at, $i - $at), 'offset' => $at, 'attrs' => $attrs];
                $pos = $i;
            } else {
                $pos = $at + 1;
            }
        }
        return $out;
    }

    private function placeholderField(
        string $type, string $tag, string $attribute, string $format, string $parent, bool $optional,
        array $modifiers, string $prefix, string $suffix, bool $cdata, string $dateFormat
    ): array {
        $map = $this->mapAttribute($attribute, "<$tag>");
        $mods = $modifiers;
        if ($format === 'price') {
            $mods[] = 'price';
        } elseif ($format === 'date') {
            $mods[] = 'date:' . $dateFormat;
        }
        $d = $this->field($type, $tag, ['kind' => $map[0] ?? 'static', 'code' => $map[1] ?? ''], [
            'modifiers' => $mods,
            'parent' => in_array($parent, Definition::PARENT, true) ? $parent : 'no',
            'prefix' => $prefix, 'suffix' => $suffix, 'cdata' => $cdata, 'optional' => $optional,
        ]);
        $this->fieldNotes($tag, $attribute, $mods);
        return $d;
    }

    private function field(string $type, string $tag, array $source, array $extra = []): array
    {
        return ['type' => $type, 'tag' => $tag, 'source' => $source] + $extra;
    }

    /** "m1|m2:a^b" to specs; names Amasty itself ignores (its switch has no default) are dropped and listed. */
    private function xmlModifiers(string $modify, string $where): array
    {
        $out = [];
        foreach ($modify === '' ? [] : explode('|', $modify) as $m) {
            if (in_array(explode(':', $m, 2)[0], Names::ALL, true)) {
                $out[] = $m;
            } else {
                $this->note('adapted', "modifier '" . preg_replace('/\d+$/', 'N', $m) . "' on $where is ignored by Amasty (no such modifier); dropped. A non-empty modify still wraps the value in CDATA there, kept as the CDATA option");
            }
        }
        return $out;
    }

    private function modifierSpec(string $name, string $arg0, string $arg1, string $where): string
    {
        if (!in_array($name, Names::ALL, true)) {
            $this->note('adapted', "modifier '$name' on $where is ignored by Amasty (no such modifier); dropped");
            return '';
        }
        return $name . ($arg0 === '' && $arg1 === '' ? '' : ':' . $arg0 . ($arg1 === '' ? '' : '^' . $arg1));
    }

    private function fieldNotes(string $tag, string $attribute, array $mods): void
    {
        $bare = strtolower(preg_replace('/^[^:]*:/', '', $tag));
        if ($bare === 'availability') {
            foreach ($mods as $m) {
                [$name, $rest] = array_pad(explode(':', $m, 2), 2, '');
                $value = $name === 'replace' ? (explode('^', $rest, 2)[1] ?? '') : '';
                if ($value !== '' && !in_array($value, self::GOOGLE_AVAILABILITY, true)) {
                    $this->note('correct', "<$tag> value \"$value\" is not a Google availability (in_stock, out_of_stock, preorder, backorder)");
                }
            }
        }
        if ($bare === 'image_link' && str_starts_with($attribute, 'gallery|')) {
            $this->note('correct', "<$tag> reads $attribute; in Amasty image 2 is the base image repeated (store-level duplicate gallery rows), kept as is here. Optional: consider image_base");
        }
        if ($bare === 'gtin' && $attribute === 'basic|sku') {
            $this->note('correct', "<$tag> is mapped from the SKU, which is not a GTIN");
        }
    }

    private function staticNote(string $tag, string $value): void
    {
        if (strtolower(preg_replace('/^[^:]*:/', '', $tag)) === 'identifier_exists' && strtoupper($value) === 'TRUE') {
            $this->note('correct', "<$tag> is fixed to TRUE for every product, also those with no GTIN or MPN+brand");
        }
        if (strtolower(preg_replace('/^[^:]*:/', '', $tag)) === 'availability' && !in_array($value, self::GOOGLE_AVAILABILITY, true)) {
            $this->note('correct', "<$tag> fixed value \"$value\" is not a Google availability");
        }
    }

    private function placeholderNote(string $fragment, string $what): void
    {
        if ($this->placeholders($fragment)) {
            $this->note('none', "$what holds a placeholder; kept as a raw fragment, which the engine does not resolve");
        }
    }

    private function note(string $kind, string $text): void
    {
        $this->notes[] = [$kind, $text];
    }

    private function decode(string $s): string
    {
        return html_entity_decode($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** @return array{0: string, 1: int} */
    private function strayText(string $s, int $pos): array
    {
        foreach (['<!--' => '-->', '<![CDATA[' => ']]>', '<?' => '?>'] as $open => $close) {
            if (substr_compare($s, $open, $pos, strlen($open)) === 0) {
                $e = strpos($s, $close, $pos);
                $to = $e === false ? strlen($s) : $e + strlen($close);
                return [substr($s, $pos, $to - $pos), $to];
            }
        }
        $next = strpos($s, '<', $pos + 1);
        $to = $next === false ? strlen($s) : $next;
        return [rtrim(substr($s, $pos, $to - $pos)), $to];
    }

    /** @return array{0: int, 1: int}|null offset of the matching close tag and the offset after it */
    private function closeOffset(string $s, string $name, int $from): ?array
    {
        $depth = 1;
        if (!preg_match_all('#<(/?)' . preg_quote($name, '#') . '(?=[\s>/])[^>]*?(/?)>#', $s, $all, PREG_OFFSET_CAPTURE | PREG_SET_ORDER, $from)) {
            return null;
        }
        foreach ($all as $t) {
            if ($t[2][0] === '/' && $t[1][0] === '') {
                continue;
            }
            $depth += $t[1][0] === '/' ? -1 : 1;
            if ($depth === 0) {
                return [$t[0][1], $t[0][1] + strlen($t[0][0])];
            }
        }
        return null;
    }
}
