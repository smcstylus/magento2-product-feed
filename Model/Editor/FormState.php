<?php
/**
 * SMCstylus_ProductFeed – Editor form values.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Editor;

use SMCstylus\ProductFeed\Model\Feed;

/** What the editor shows for a stored feed. A key the engine treats as "default" is shown with that default. */
class FormState
{
    /** The price format as the engine reads it when a key is absent (Modifier\Chain, Source\Price). */
    public const FORMAT_DEFAULTS = ['currency' => '', 'currency_show' => true, 'decimals' => 2, 'decimal_point' => '.', 'thousands' => '',
        'date' => 'Y-m-d', 'tax' => 'incl'];

    public static function fromFeed(Feed $f): array
    {
        $c = $f->getSettings('content');
        $g = $f->getSettings('general');
        $xml = $f->getFormat() === 'xml';
        $d = $f->getSettings('delivery');
        return [
            'name' => $f->getName(), 'filename' => $f->getFilename(), 'is_active' => $f->getIsActive() ? '1' : '0',
            'store_id' => (string)$f->getStoreId(), 'channel' => $f->getChannel(), 'file_format' => $f->getFormat(),
            'compress' => (string)($g['compress'] ?? 'none'), 'budget_seconds' => (string)($g['budget_seconds'] ?? ''),
            'notify_success' => !empty($g['notify_success']) ? '1' : '0',
            'delimiter' => (string)($c['delimiter'] ?? ','), 'enclosure' => (string)($c['enclosure'] ?? '"'),
            'header' => !$xml && ($c['header'] ?? true) ? '1' : '0', 'excel_safe' => !empty($c['excel_safe']) ? '1' : '0',
            'bom' => !empty($c['bom']) ? '1' : '0', 'item_tag' => (string)($c['item_tag'] ?? ''),
            'xml_header' => $xml ? (string)($c['header'] ?? '') : '', 'xml_footer' => (string)($c['footer'] ?? ''),
            'fields' => array_values(array_map(static fn($def) => $def->toArray(), $f->getFields())),
            'format' => $f->getSettings('format') + self::FORMAT_DEFAULTS,
            'quick' => (array)($f->getSettings('conditions')['quick'] ?? []),
            'mode' => $f->getMode(),
            'schedule' => ['days' => array_map('strval', (array)($f->getSchedule()['days'] ?? [])), 'times' => (array)($f->getSchedule()['times'] ?? [])],
            'utm' => $f->getSettings('analytics'),
            'delivery' => ['type' => (string)($d['type'] ?? 'none'), 'host' => (string)($d['host'] ?? ''), 'port' => (string)($d['port'] ?? ''),
                'user' => (string)($d['user'] ?? ''), 'password' => '', 'path' => (string)($d['path'] ?? ''),
                'passive' => ($d['passive'] ?? true) !== false ? '1' : '0', 'ca_path' => (string)($d['ca_path'] ?? '')],
            'safety' => $f->getSafety(),
        ];
    }

    /** The post a browser sends for this state: unchecked boxes are simply absent. */
    public static function toPost(array $s): array
    {
        $post = $s;
        foreach (['is_active', 'notify_success', 'header', 'excel_safe', 'bom'] as $flag) {
            if (($post[$flag] ?? '0') === '0') {
                unset($post[$flag]);
            }
        }
        $fmt = (array)$post['format'];
        empty($fmt['currency_show']) && $fmt = array_diff_key($fmt, ['currency_show' => 1]);
        $post['format'] = array_map(static fn($v) => is_bool($v) ? '1' : $v, $fmt);
        if (($post['delivery']['passive'] ?? '1') === '0') {
            unset($post['delivery']['passive']);
        }
        $post['fields_json'] = json_encode($post['fields']);
        unset($post['fields']);
        foreach ((array)$post['quick'] as $k => $v) {
            if (!is_array($v)) {
                $post['quick'][$k] = $v ? '1' : '0';
            }
        }
        return ['feed' => $post];
    }
}
