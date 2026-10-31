<?php
/**
 * SMCstylus_ProductFeed – Magebees template import.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Import\Magebees;

use Magento\Framework\App\ResourceConnection;
use SMCstylus\ProductFeed\Model\Field\Schema;
use SMCstylus\ProductFeed\Model\Modifier\Names;

/**
 * Magebees feed templates (magebees_productfeed_templates, read only) to channel templates stored in
 * smcstylus_product_feed_template, named "Imported: <name>". Whatever cannot be mapped is kept as a raw field
 * or dropped and listed in the notes, never silently.
 */
class TemplateImporter
{
    private const DELIMITERS = ['pipe' => '|', 'comma' => ',', 'semicolon' => ';', 'tab' => 'tab'];
    private const ENCLOSURES = ['double_quote' => '"', 'single_quote' => "'", 'none' => 'none'];
    private const HEADER_VARS = [
        '{{StoreManager.baseurl}}' => '{{store_url}}', '{{ context.store.base_url }}' => '{{store_url}}',
        '{{StoreManager.frontname}}' => '{{store_name}}',
    ];

    /** @var string[] */
    private array $notes = [];

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /** @return array{available: bool, dry_run: bool, templates: array<int, array{source_id: int, name: string, code: string, action: string, notes: string[]}>} */
    public function run(bool $dryRun): array
    {
        $db = $this->resource->getConnection();
        $source = $this->resource->getTableName('magebees_productfeed_templates');
        $target = $this->resource->getTableName('smcstylus_product_feed_template');
        $out = ['available' => $db->isTableExists($source), 'dry_run' => $dryRun, 'templates' => []];
        if (!$out['available']) {
            return $out;
        }
        foreach ($db->fetchAll("SELECT id, name, type, content FROM $source ORDER BY id") as $row) {
            $id = (int)$row['id'];
            $code = 'magebees_' . $id;
            $item = ['source_id' => $id, 'name' => (string)$row['name'], 'code' => $code, 'action' => '', 'notes' => []];
            if ($db->fetchOne("SELECT 1 FROM $target WHERE source = 'magebees' AND source_id = ?", [$id])) {
                $item['action'] = 'skipped';
                $out['templates'][] = $item;
                continue;
            }
            $c = $this->convert($row);
            $item['notes'] = $c['notes'];
            $errors = Schema::validate($c['template']['fields']);
            if ($errors) {
                $item['action'] = 'failed';
                array_push($item['notes'], ...$errors);
            } else {
                $item['action'] = $dryRun ? 'would import' : 'imported';
                $dryRun || $db->insert($target, ['code' => $code, 'source' => 'magebees', 'source_id' => $id,
                    'definition' => json_encode($c['template'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)]);
            }
            $out['templates'][] = $item;
        }
        return $out;
    }

    public function text(array $report): string
    {
        if (!$report['available']) {
            return "Magebees template table not found; nothing to import.\n";
        }
        $out = sprintf("Magebees templates%s: %d\n", $report['dry_run'] ? ' (dry run, nothing written)' : '', count($report['templates']));
        foreach ($report['templates'] as $t) {
            $out .= sprintf("\n[%d] Imported: %s -> %s: %s\n", $t['source_id'], $t['name'], $t['code'], $t['action']);
            foreach ($t['notes'] as $n) {
                $out .= "  - $n\n";
            }
        }
        return $out;
    }

    /** @return array{template: array, notes: string[]} */
    public function convert(array $row): array
    {
        $this->notes = [];
        $content = json_decode((string)$row['content'], true);
        if (!is_array($content)) {
            $content = [];
            $this->note('content is not readable JSON; the template has no fields');
        }
        $isXml = ($row['type'] ?? '') === 'xml';
        $settings = [];
        if ($isXml) {
            $settings = ['header' => strtr((string)($content['xml_header'] ?? ''), self::HEADER_VARS),
                'footer' => (string)($content['xml_footer'] ?? ''), 'item_tag' => $this->itemTag((string)($content['feed_xml_item'] ?? 'item'))];
            if (str_contains($settings['header'], '{{time}}')) {
                $this->note('the header uses {{time}}, which is written as it is; use {{date}} (date and time)');
            }
            $fields = $this->xmlFields((string)($content['xml_body'] ?? ''));
        } else {
            $d = (string)($content['csv_delimiter'] ?? 'comma');
            $e = (string)($content['csv_enclosure'] ?? 'double_quote');
            isset(self::DELIMITERS[$d]) || $this->note("delimiter \"$d\" is not known; a comma is used");
            $settings = ['delimiter' => self::DELIMITERS[$d] ?? ',', 'enclosure' => self::ENCLOSURES[$e] ?? '"',
                'header' => (string)($content['csv_header'] ?? '1') === '1'];
            $fields = $this->csvFields($content);
        }
        $preview = [];
        foreach ($fields as $f) {
            ($f['type'] ?? '') !== 'raw' && ($f['type'] ?? '') !== 'group' && $preview[] = $f['tag'];
        }
        $slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower((string)$row['name'])), '-') ?: 'feed';
        return ['notes' => $this->notes, 'template' => [
            'order' => 200, 'label' => 'Imported: ' . $row['name'],
            'description' => 'Imported from the Magebees template "' . $row['name'] . '".',
            'mark' => 'MB', 'tone' => 'c', 'format' => $isXml ? 'xml' : 'csv', 'filename' => $slug . ($isXml ? '.xml' : '.csv'),
            'preview' => array_slice($preview, 0, 5), 'inputs' => [], 'content' => $settings, 'fields' => $fields,
        ]];
    }

    private function itemTag(string $tag): string
    {
        $name = preg_split('/\s+/', trim($tag))[0] ?: 'item';
        if (trim($tag) !== $name) {
            $this->note("the item tag \"$tag\" carries attributes, which cannot be read per product; \"$name\" is used");
        }
        return $name;
    }

    private function xmlFields(string $body): array
    {
        $out = [];
        $end = 0;
        preg_match_all('#<([A-Za-z_][\w.:-]*)>(.*?)</\1>#s', $body, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($m as $hit) {
            $start = $hit[0][1];
            $this->stray(substr($body, $end, $start - $end), $out);
            $end = $start + strlen($hit[0][0]);
            $tag = $hit[1][0];
            $inner = trim((string)preg_replace('/^\s*<!\[CDATA\[(.*)\]\]>\s*$/s', '$1', trim($hit[2][0])));
            if (str_contains($inner, '<')) {
                $out[] = ['type' => 'raw', 'raw' => $hit[0][0]];
                $this->note("<$tag> holds nested tags; kept as a raw fragment, which the engine does not resolve");
                continue;
            }
            $ph = $this->placeholders($inner);
            if (!$ph) {
                $out[] = ['type' => 'static', 'tag' => $tag, 'source' => ['kind' => 'static', 'code' => html_entity_decode($inner, ENT_XML1 | ENT_QUOTES, 'UTF-8')]];
            } elseif (count($ph) > 1) {
                $out[] = ['type' => 'raw', 'raw' => $hit[0][0]];
                $this->note("<$tag> holds " . count($ph) . ' placeholders; kept as a raw fragment, which the engine does not resolve');
            } else {
                $out[] = $this->field($tag, $ph[0]['attrs'], html_entity_decode(substr($inner, 0, $ph[0]['at']), ENT_XML1 | ENT_QUOTES, 'UTF-8'),
                    html_entity_decode(substr($inner, $ph[0]['at'] + $ph[0]['len']), ENT_XML1 | ENT_QUOTES, 'UTF-8'));
            }
        }
        $this->stray(substr($body, $end), $out);
        return $out;
    }

    private function stray(string $text, array &$out): void
    {
        if (trim($text) !== '') {
            $out[] = ['type' => 'raw', 'raw' => trim($text)];
            $this->note('text outside tags kept as a raw fragment: ' . mb_substr(trim($text), 0, 40));
        }
    }

    private function csvFields(array $c): array
    {
        $out = [];
        foreach (array_keys((array)($c['name'] ?? [])) as $i) {
            $name = trim((string)$c['name'][$i]);
            $attr = (string)($c['attr'][$i] ?? '');
            if ($name === '' && ($attr === '' || $attr === 'please-select')) {
                $this->note('column ' . ($i + 1) . ' has no name and no source; left out');
                continue;
            }
            if ($name === '') {
                $name = 'column_' . ($i + 1);
                $this->note('column ' . ($i + 1) . " has no header; named $name");
            }
            $out[] = $this->field($name, [
                'type' => (string)($c['type'][$i] ?? 'attribute'), 'value' => $attr, 'text' => (string)($c['txt'][$i] ?? ''),
                'format' => (string)($c['format'][$i] ?? 'as_is'), 'length' => (string)($c['length'][$i] ?? ''), 'parent' => (string)($c['parent'][$i] ?? 'no'),
            ], '', '');
        }
        return $out;
    }

    /** @param array<string, string> $a type, value (attribute code or text), format, length, parent, cdata */
    private function field(string $tag, array $a, string $prefix, string $suffix): array
    {
        $type = $a['type'] ?? 'attribute';
        $value = $a['value'] ?? '';
        if ($type === 'text') {
            return ['type' => 'static', 'tag' => $tag, 'source' => ['kind' => 'static', 'code' => $a['text'] ?? $value]];
        }
        $source = $type === 'category' ? ['computed', 'category_mapped'] : $this->source($value, $tag);
        if ($type === 'category') {
            $this->note("<$tag> is a category field -> category_mapped; fill the category map of the feed");
        }
        if ($source === null) {
            return ['type' => 'static', 'tag' => $tag, 'source' => ['kind' => 'static', 'code' => '']];
        }
        $mods = [];
        $format = $a['format'] ?? 'as_is';
        if (in_array($format, Names::ALL, true)) {
            $mods[] = $format;
        } elseif ($format !== 'as_is' && $format !== '') {
            $this->note("<$tag> format \"$format\" is not known here; dropped");
        }
        if (($a['length'] ?? '') !== '' && ctype_digit($a['length'])) {
            // the cut comes before the price format, which appends the currency
            $format === 'price' ? array_unshift($mods, 'length:' . $a['length']) : $mods[] = 'length:' . $a['length'];
        }
        $parent = $a['parent'] ?? 'no';
        return array_filter([
            'type' => 'field', 'tag' => $tag, 'source' => ['kind' => $source[0], 'code' => $source[1]], 'modifiers' => $mods,
            'parent' => in_array($parent, ['yes', 'if_empty'], true) ? $parent : 'no',
            'prefix' => $prefix, 'suffix' => $suffix, 'cdata' => ($a['cdata'] ?? '') === 'yes',
        ], static fn($v, $k) => !in_array($k, ['modifiers', 'prefix', 'suffix', 'cdata'], true) || $v, ARRAY_FILTER_USE_BOTH);
    }

    /** @return array{0: string, 1: string}|null */
    private function source(string $value, string $tag): ?array
    {
        if ($value === '' || $value === 'please-select') {
            $this->note("<$tag> has no source chosen in Magebees; written empty");
            return null;
        }
        if (preg_match('/^image_([1-9]|10)$/', $value, $m)) {
            return ['computed', 'gallery_all_' . $m[1]];
        }
        $map = ['url' => 'url_short', 'image' => 'image_base', 'thumbnail' => 'image_thumbnail', 'small_image' => 'image_small',
            'is_in_stock' => 'stock_status', 'category' => 'category_deepest'];
        if (isset($map[$value])) {
            $value === 'category' && $this->note("<$tag> category -> category_deepest (name of the last category)");
            return ['computed', $map[$value]];
        }
        return in_array($value, ['price', 'final_price', 'special_price', 'qty'], true) ? ['computed', $value] : ['attribute', $value];
    }

    /** @return array<int, array{at: int, len: int, attrs: array<string, string>}> */
    private function placeholders(string $s): array
    {
        $out = [];
        preg_match_all('/\{(type=(?:"[^"]*"|\'[^\']*\')[^{}]*)\}/', $s, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($m as $hit) {
            preg_match_all('/(\w+)=(?:"([^"]*)"|\'([^\']*)\')/', $hit[1][0], $kv, PREG_SET_ORDER);
            $attrs = [];
            foreach ($kv as $p) {
                $attrs[$p[1]] = ($p[2] ?? '') !== '' ? $p[2] : ($p[3] ?? '');
            }
            $out[] = ['at' => $hit[0][1], 'len' => strlen($hit[0][0]), 'attrs' => $attrs];
        }
        return $out;
    }

    private function note(string $text): void
    {
        in_array($text, $this->notes, true) || $this->notes[] = $text;
    }
}
