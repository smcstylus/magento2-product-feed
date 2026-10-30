<?php
/**
 * SMCstylus_ProductFeed – Channel templates.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Channel;

use Magento\Framework\App\ResourceConnection;

/**
 * Channel templates: one JSON file per channel in etc/channels/ (adding a channel is adding a file), plus the templates
 * imported from other modules, stored in smcstylus_product_feed_template and listed after the shipped ones.
 */
class Registry
{
    private ?array $channels = null;

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * @return array<string, array{label: string, description: string, format: string, fields: array, inputs: array,
     *     mark: string, tone: string, filename: string, preview: string[]}>
     */
    public function all(): array
    {
        if ($this->channels === null) {
            $list = [];
            foreach (glob(dirname(__DIR__, 2) . '/etc/channels/*.json') ?: [] as $file) {
                $d = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
                $d['order'] = (int)($d['order'] ?? 100);
                $list[basename($file, '.json')] = $d;
            }
            $db = $this->resource->getConnection();
            $table = $this->resource->getTableName('smcstylus_product_feed_template');
            if ($db->isTableExists($table)) {
                foreach ($db->fetchAll("SELECT code, definition FROM $table ORDER BY template_id") as $r) {
                    $d = json_decode((string)$r['definition'], true) ?: [];
                    $list[$r['code']] = $d + ['label' => $r['code'], 'description' => '', 'format' => 'csv', 'order' => 200, 'inputs' => [], 'fields' => [], 'preview' => [], 'mark' => 'IMP', 'tone' => 'c'];
                }
            }
            uasort($list, static fn(array $a, array $b) => $a['order'] <=> $b['order']);
            $this->channels = $list;
        }
        return array_map(static function (array $d): array {
            $d['label'] = (string)__($d['label']);
            $d['description'] = (string)__($d['description']);
            foreach ($d['inputs'] as &$in) {
                foreach (['label', 'help', 'help_label'] as $k) {
                    isset($in[$k]) && $in[$k] = (string)__($in[$k]);
                }
            }
            return $d;
        }, $this->channels);
    }

    public function has(string $code): bool
    {
        return isset($this->all()[$code]);
    }

    /**
     * The template's fields with the step 2 inputs filled in. A field that "needs" an empty input is left out.
     *
     * @param array<string, string> $inputs
     * @return array[] raw field arrays, as stored
     */
    public function fields(string $code, array $inputs, string $currency): array
    {
        $channel = $this->all()[$code];
        $values = [];
        foreach ($channel['inputs'] as $in) {
            $v = trim((string)($inputs[$in['code']] ?? ''));
            if ($in['type'] === 'price' && $v !== '') {
                $v = number_format((float)$v, 2, '.', '') . ' ' . $currency;
            }
            $values['{' . $in['code'] . '}'] = $v;
        }
        $fill = function (array $fields) use (&$fill, $inputs, $values): array {
            $out = [];
            foreach ($fields as $f) {
                if (isset($f['needs']) && trim((string)($inputs[$f['needs']] ?? '')) === '') {
                    continue;
                }
                unset($f['needs']);
                if (isset($f['source']['code'])) {
                    $f['source']['code'] = strtr($f['source']['code'], $values);
                }
                isset($f['tag']) && $f['tag'] = strtr($f['tag'], $values);
                if (isset($f['children'])) {
                    $f['children'] = $fill($f['children']);
                }
                $out[] = $f;
            }
            return $out;
        };
        return $fill($channel['fields']);
    }
}
