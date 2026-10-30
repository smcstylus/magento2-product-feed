<?php
/**
 * SMCstylus_ProductFeed – Modifier chain.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Modifier;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use SMCstylus\MainCore\Logger\LoggerManager;

/**
 * Table-driven: one match arm per modifier, all string work multibyte-safe.
 * Syntax name[:arg[^arg2[^arg3]]]; single-argument modifiers use the text before the first '^'.
 */
class Chain implements ChainInterface
{
    /** @var array<string, true> unknown names already warned about, per feed run (ctx run_id) */
    private array $warned = [];

    public function __construct(
        private readonly LoggerManager $loggerManager,
        private readonly TimezoneInterface $timezone
    )
    {
    }

    public function apply(string $value, array $modifiers, array $ctx): string
    {
        foreach ($modifiers as $spec) {
            [$name, $rest] = array_pad(explode(':', (string)$spec, 2), 2, '');
            $name = trim($name);
            $args = explode('^', $rest);
            if (!in_array($name, Names::ALL, true)) {
                $key = ($ctx['feed_id'] ?? 0) . '|' . ($ctx['run_id'] ?? '') . '|' . $name;
                if (!isset($this->warned[$key])) {
                    $this->warned[$key] = true;
                    $this->loggerManager->getForModule('SMCstylus_ProductFeed')
                        ->warning("Unknown modifier '$name' skipped (feed " . ($ctx['feed_id'] ?? 0) . ')');
                }
                continue;
            }
            $value = $this->run($name, $value, $args, $ctx);
        }
        return $value;
    }

    private function run(string $name, string $v, array $a, array $ctx): string
    {
        $num = is_numeric($v);
        return match ($name) {
            'strip_tags' => strip_tags(strtr($this->dropTags($v), ["\n" => '', "\r" => ''])),
            'html_escape' => $this->escape($v),
            'google_html_escape' => $this->escape(trim($this->dropTags($v))),
            'remove_widget_html' => (string)preg_replace('/\{\{([\s\S]+?)}}/', '', $v),
            'lowercase' => mb_strtolower($v, 'UTF-8'),
            'uppercase' => mb_strtoupper($v, 'UTF-8'),
            'capitalize' => $this->upperFirst(mb_strtolower($v, 'UTF-8')),
            'capitalize_each_word' => mb_convert_case($v, MB_CASE_TITLE, 'UTF-8'),
            'length' => $a[0] === '' ? $v : mb_substr($v, 0, max(0, (int)$a[0]), 'UTF-8'),
            'prepend' => $a[0] . $v,
            'append' => $v . $a[0],
            'replace' => $a[0] === '' ? $v : str_replace($a[0], $a[1] ?? '', $v),
            'if_empty' => $v === '' ? $a[0] : $v,
            'if_not_empty' => $v !== '' ? $a[0] : $v,
            'full_if_not_empty' => $v === '' ? $a[0] : ($a[1] ?? ''),
            'round' => $num ? (string)round((float)$v, (int)$a[0]) : $v,
            'integer' => (string)(int)$v,
            'ceil' => $num ? (string)ceil((float)$v) : $v,
            'floor' => $num ? (string)floor((float)$v) : $v,
            'number_format' => $num ? number_format((float)$v, (int)($a[0] === '' ? 2 : $a[0]), $a[1] ?? '.', $a[2] ?? ',') : $v,
            'date' => $this->date($v, $a[0] === '' ? 'Y-m-d' : $a[0], $ctx),
            'price' => $num ? $this->price((float)$v, $ctx) : $v,
            'to_secure_url' => str_starts_with($v, 'http://') ? 'https://' . substr($v, 7) : $v,
            'to_unsecure_url' => str_starts_with($v, 'https://') ? 'http://' . substr($v, 8) : $v,
            'trim' => preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $v) ?? $v,
            'json_escape' => substr((string)json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), 1, -1),
        };
    }

    /** Feed format settings (decimals, point, thousands, currency, show code); without them 2 decimals and the store currency. */
    private function price(float $v, array $ctx): string
    {
        $f = (array)($ctx['format'] ?? []);
        $out = number_format($v, (int)($f['decimals'] ?? 2), (string)($f['decimal_point'] ?? '.'), (string)($f['thousands'] ?? ''));
        $code = (string)(($f['currency'] ?? '') !== '' ? $f['currency'] : ($ctx['currency'] ?? ''));
        return $out . (($f['currency_show'] ?? true) && $code !== '' ? ' ' . $code : '');
    }

    private function upperFirst(string $s): string
    {
        return mb_strtoupper(mb_substr($s, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($s, 1, null, 'UTF-8');
    }

    private function escape(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
    }

    /** Stored dates are UTC; the output is shown in the feed store's timezone. */
    private function date(string $v, string $format, array $ctx): string
    {
        try {
            $tz = new \DateTimeZone($this->timezone->getConfigTimezone('store', $ctx['store_id'] ?? null));
            return $v === '' ? $v : (new \DateTimeImmutable($v, new \DateTimeZone('UTC')))->setTimezone($tz)->format($format);
        } catch (\Exception) {
            return $v;
        }
    }

    /** Removes script/style/canvas elements, then reduces every remaining tag to its bare name. */
    private function dropTags(string $v): string
    {
        $v = (string)preg_replace('#<(script|style|canvas)\b[^>]*>.*?</\1\s*>#is', '', $v);
        return (string)preg_replace('#<([a-z][a-z0-9]*)\b[^>]*?(/?)>#i', '<$1$2>', $v);
    }
}
