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

    /** Text editor mode: our own placeholder attributes are read and bad syntax is reported instead of kept raw. */
    private bool $native = false;

    /** @var array<int, array{0: int, 1: string}> offset and message of every syntax problem (native mode) */
    private array $errors = [];

    private const MAX_ERRORS = 50;

    /** @var int[] offset of every "\n" in the text being parsed (native mode) */
    private array $newlines = [];

    /** @var int[] offset where each top-level node starts (native mode) */
    private array $starts = [];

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

    /**
     * Editor text to definitions. XML: tags with {source="kind|code" modify="a|b" parent optional cdata type from max}
     * or Amasty's {attribute="group|code" format modify ...}. CSV: one "column = value" line per column, the value
     * written like the inside of an XML tag.
     *
     * @return array{0: Definition[], 1: string[], 2: int[]} definitions, errors with line numbers, first line of each top-level field
     */
    public function parseText(string $text, string $format): array
    {
        $this->notes = [];
        $this->categorySets = [];
        $this->errors = [];
        $this->starts = [];
        $this->native = true;
        $text = str_replace("\r\n", "\n", $text);
        try {
            if ($format === 'xml') {
                $nodes = $this->nodes($text, 'Y-m-d', 0, true)[0];
            } else {
                $nodes = $this->csvLines($text);
            }
        } finally {
            $this->native = false;
        }
        $this->newlines = [];
        for ($o = -1; ($o = strpos($text, "\n", $o + 1)) !== false;) {
            $this->newlines[] = $o;
        }
        $errors = [];
        foreach (array_slice($this->errors, 0, self::MAX_ERRORS) as [$at, $msg]) {
            $errors[] = (string)__('line %1: %2', $this->lineOf($at), $msg);
        }
        if (count($this->errors) > self::MAX_ERRORS) {
            $errors[] = (string)__('…and %1 more', count($this->errors) - self::MAX_ERRORS);
        }
        $lines = array_map(fn(int $at) => $this->lineOf($at), $this->starts);
        return [$errors ? [] : array_map([Definition::class, 'fromArray'], $nodes), $errors, $lines];
    }

    /** Line of an offset: 1 + the newlines before it, by binary search in the offsets found once per parse. */
    private function lineOf(int $at): int
    {
        [$lo, $hi] = [0, count($this->newlines)];
        while ($lo < $hi) {
            $mid = intdiv($lo + $hi, 2);
            $this->newlines[$mid] < $at ? $lo = $mid + 1 : $hi = $mid;
        }
        return $lo + 1;
    }

    private function problem(int $at, string $msg): void
    {
        $this->errors[] = [$at, $msg];
    }

    /** @return array[] */
    private function csvLines(string $text): array
    {
        $out = [];
        $pos = 0;
        foreach (explode("\n", $text) as $line) {
            $at = $pos;
            $pos += strlen($line) + 1;
            if (trim($line) === '') {
                continue;
            }
            $this->starts[] = $at;
            $name = '';
            $i = 0;
            $n = strlen($line);
            while ($i < $n && $line[$i] !== '=') {
                if ($line[$i] === '\\' && $i + 1 < $n) {
                    $i++;
                }
                $name .= $line[$i++];
            }
            if ($i >= $n) {
                $this->problem($at, (string)__('expected "column name = value"'));
                continue;
            }
            if (str_ends_with($name, ' ')) {
                $name = substr($name, 0, -1);
            }
            $value = substr($line, $i + 1);
            if (str_starts_with($value, ' ')) {
                $value = substr($value, 1);
            }
            if ($name === '') {
                $this->problem($at, (string)__('the column name is empty'));
                continue;
            }
            $out[] = str_starts_with($value, '{raw="') ? $this->rawToken($value, $at, $name) : $this->leaf($name, $value, $value, 'Y-m-d', $at + $i + 1);
        }
        return $out;
    }

    /** @return array raw definition from a standalone {raw="…"} token */
    private function rawToken(string $s, int $at, string $name = ''): array
    {
        $ph = $this->placeholders($s);
        if (!$ph || $ph[0]['offset'] !== 0 || trim(substr($s, strlen($ph[0]['text']))) !== '') {
            $this->problem($at, (string)__('bad {raw="…"} fragment'));
        }
        return ['type' => 'raw', 'raw' => $ph[0]['attrs']['raw'] ?? ''] + ($name !== '' ? ['tag' => $name] : []);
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
    private function nodes(string $s, string $dateFormat, int $base = 0, bool $top = false): array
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
            $top && $this->starts[] = $base + $pos;
            if ($this->native && substr_compare($s, '{raw="', $pos, 6) === 0) {
                $ph = $this->placeholders($s, $pos);
                $out[] = $this->rawToken(substr($s, $pos, $ph ? strlen($ph[0]['text']) : 0), $base + $pos);
                $pos += $ph ? strlen($ph[0]['text']) : $len;
                continue;
            }
            if (!preg_match('#\G<([A-Za-z_][\w.:-]*)((?:\s[^<>]*?)?)(/?)>#', $s, $m, 0, $pos)) {
                $mixed = true;
                [$text, $pos] = $this->strayText($s, $pos);
                if ($this->native && !str_starts_with($text, '<!--') && !str_starts_with($text, '<?') && !str_starts_with($text, '<![CDATA[')) {
                    $this->problem($base + $pos - strlen($text), (string)__('unexpected text "%1" (every value belongs inside a tag)', mb_substr(trim($text), 0, 30)));
                }
                $out[] = ['type' => 'raw', 'raw' => $text];
                $this->placeholderNote($text, 'text outside tags');
                continue;
            }
            [$open, $name, $attrs, $self] = $m;
            $start = $pos;
            $pos += strlen($open);
            $innerStart = $pos;
            if ($self === '/') {
                $inner = '';
                $whole = $open;
            } else {
                $end = $this->closeOffset($s, $name, $pos);
                if ($end === null) {
                    $mixed = true;
                    $text = substr($s, $start);
                    $this->problem($base + $start, (string)__('<%1> is never closed', $name));
                    $out[] = ['type' => 'raw', 'raw' => $text];
                    $this->placeholderNote($text, "unclosed <$name>");
                    break;
                }
                $inner = substr($s, $pos, $end[0] - $pos);
                $whole = substr($s, $start, $end[1] - $start);
                $pos = $end[1];
            }
            $out[] = $this->element($name, trim($attrs), $inner, $whole, $self === '/', $dateFormat, $base + $innerStart);
        }
        return [$out, $mixed];
    }

    private function element(string $tag, string $attrs, string $inner, string $whole, bool $self, string $dateFormat, int $at = 0): array
    {
        if ($attrs !== '' && !$this->native) {
            $this->placeholderNote($whole, "<$tag $attrs>");
            return ['type' => 'raw', 'raw' => $whole];
        }
        // the editor text keeps attributes in the tag name, as the engine writes them
        $attrs !== '' && $tag .= ' ' . $attrs;
        if (str_contains($inner, '<')) {
            $props = [];
            if ($this->native && preg_match('/^\s*\{type="group"/', $inner) && ($ph = $this->placeholders($inner)) && ($ph[0]['attrs']['type'] ?? '') === 'group') {
                $cut = $ph[0]['offset'] + strlen($ph[0]['text']);
                $props = $this->nativeProps($ph[0]['attrs']);
                $inner = substr($inner, $cut);
                $at += $cut;
            }
            [$children, $mixed] = $this->nodes($inner, $dateFormat, $at);
            if ($mixed || !$children) {
                $this->placeholderNote($whole, "<$tag> with mixed content");
                return ['type' => 'raw', 'raw' => $whole];
            }
            return ['type' => 'group', 'tag' => $tag, 'children' => $children] + $props;
        }
        return $this->leaf($tag, $inner, $whole, $dateFormat, $at);
    }

    /** One value: fixed text, or text around a single placeholder. */
    private function leaf(string $tag, string $inner, string $whole, string $dateFormat, int $at): array
    {
        $ph = $this->placeholders($inner);
        $found = count($ph);
        if ($this->native && preg_match_all('/\{(?:attribute|source|type)="/', $inner) !== $found) {
            $this->problem($at, (string)__('<%1> has a placeholder that is not closed with } or has a bad attribute', $tag));
        }
        if ($found === 0) {
            $value = $this->decode($inner);
            $this->staticNote($tag, $value);
            return $this->field('static', $tag, ['kind' => 'static', 'code' => $value]);
        }
        if ($found > 1) {
            $this->native && $this->problem($at, (string)__('<%1> holds %2 placeholders; use one per value', $tag, $found));
            $this->note('none', "<$tag> holds $found placeholders; kept as a raw fragment, which the engine does not resolve");
            return ['type' => 'raw', 'raw' => $whole];
        }
        $a = $ph[0]['attrs'];
        $before = $this->decode(substr($inner, 0, $ph[0]['offset']));
        $after = $this->decode(substr($inner, $ph[0]['offset'] + strlen($ph[0]['text'])));
        if ($this->native && isset($a['source'])) {
            [$kind, $code] = array_pad(explode('|', $a['source'], 2), 2, '');
            return $this->field((string)($a['type'] ?? 'field'), $tag, ['kind' => $kind, 'code' => $code], ['prefix' => $before, 'suffix' => $after] + $this->nativeProps($a));
        }
        if ($this->native && !isset($a['attribute'])) {
            $this->problem($at, (string)__('<%1> placeholder needs source="kind|code" or attribute="group|code"', $tag));
            return $this->field('static', $tag, ['kind' => 'static', 'code' => '']);
        }
        $modify = $a['modify'] ?? '';
        return $this->placeholderField(
            'field', $tag, $a['attribute'], $a['format'] ?? 'as_is', $a['parent'] ?? 'no', ($a['optional'] ?? '') === 'yes',
            $this->xmlModifiers($modify, "<$tag>"), $before, $after, $modify !== '' && $modify !== '0', $dateFormat
        );
    }

    /** @return array settings every native placeholder can carry (also the one that opens a group) */
    private function nativeProps(array $a): array
    {
        $props = [
            'modifiers' => $this->splitModifiers($a['modify'] ?? ''), 'parent' => $a['parent'] ?? 'no',
            'cdata' => ($a['cdata'] ?? '') === 'yes', 'optional' => ($a['optional'] ?? '') === 'yes',
            'repeat' => ['from' => $a['from'] ?? 'gallery', 'max' => (int)($a['max'] ?? 1)],
        ];
        if (isset($a['source'])) {
            [$kind, $code] = array_pad(explode('|', $a['source'], 2), 2, '');
            $props['source'] = ['kind' => $kind, 'code' => $code];
        }
        return $props;
    }

    /** @return string[] modifier specs; "|" separates, "\\|" is a literal pipe and "\\\\" a backslash */
    private function splitModifiers(string $s): array
    {
        $out = [];
        $cur = '';
        for ($i = 0, $n = strlen($s); $i < $n; $i++) {
            if ($s[$i] === '\\' && $i + 1 < $n) {
                $cur .= $s[++$i];
            } elseif ($s[$i] === '|') {
                $out[] = $cur;
                $cur = '';
            } else {
                $cur .= $s[$i];
            }
        }
        return $s === '' ? [] : array_merge($out, [$cur]);
    }

    /**
     * {attribute="…" format="…" …} placeholders. Attribute values are scanned as quoted strings, so "}" and
     * text like format=" inside a value do not end or confuse the placeholder; \" is a quote inside a value.
     *
     * @return array<int, array{text: string, offset: int, attrs: array<string, string>}>
     */
    private function placeholders(string $s, int $from = 0): array
    {
        $out = [];
        $pos = $from;
        $len = strlen($s);
        $start = $this->native ? '/\{(?:attribute|source|type|raw)="/' : '/\{attribute="/';
        while (preg_match($start, $s, $sm, PREG_OFFSET_CAPTURE, $pos)) {
            $at = $sm[0][1];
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
                    if ($this->native && $s[$i] === '\\' && isset(['\\' => 1, 'n' => 1, 'r' => 1][$s[$i + 1] ?? ''])) {
                        $v .= ['\\' => '\\', 'n' => "\n", 'r' => "\r"][$s[$i + 1]];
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
