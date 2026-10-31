<?php
/**
 * SMCstylus_ProductFeed – Field list as editable text.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Editor;

use SMCstylus\ProductFeed\Model\Field\Definition;
use SMCstylus\ProductFeed\Model\Field\Schema;
use SMCstylus\ProductFeed\Model\Import\Amasty\TemplateParser;

/**
 * The text view of the Content tab. XML: the item body as tags with Amasty-style placeholders,
 * <g:title>{source="attribute|name" modify="trim"}</g:title>. CSV: one "Column name = value" line per column, the value
 * written like the inside of an XML tag. parse(serialize(defs)) gives the same definitions back.
 */
class TemplateText
{
    private const DEFAULT_REPEAT = ['from' => 'gallery', 'max' => 1];

    public function __construct(private readonly TemplateParser $parser)
    {
    }

    /** @param Definition[] $defs */
    public function serialize(array $defs, string $format): string
    {
        if ($format !== 'xml') {
            return implode("\n", array_map(fn(Definition $d) => $this->csvLine($d), $defs)) . ($defs ? "\n" : '');
        }
        return implode("\n", array_map(fn(Definition $d) => $this->node($d, ''), $defs)) . ($defs ? "\n" : '');
    }

    /** @return array{0: Definition[], 1: string[]} definitions and errors (line numbers included, schema errors too) */
    public function parse(string $text, string $format): array
    {
        [$defs, $errors, $lines] = $this->parser->parseText($text, $format);
        if ($errors) {
            return [[], $errors];
        }
        $problems = Schema::validate(array_map(static fn(Definition $d) => $d->toArray(), $defs));
        foreach ($problems as $p) {
            // "#3 (tag): ..." names the third top-level field; say which line it starts on
            $errors[] = preg_replace_callback('/^#(\d+)/', static fn(array $m) => (string)__('line %1', $lines[(int)$m[1] - 1] ?? '?'), $p);
        }
        return [$errors ? [] : $defs, $errors];
    }

    private function csvLine(Definition $d): string
    {
        $name = preg_replace('/^ | $/', '\\\\ ', str_replace(['\\', '='], ['\\\\', '\\='], $d->tag));
        $value = $d->type === 'raw' ? $this->rawToken($d->raw) : $this->inner($d);
        return $name . ' = ' . str_replace(["\r", "\n"], ['&#13;', '&#10;'], $value);
    }

    private function node(Definition $d, string $indent): string
    {
        if ($d->type === 'raw') {
            return $indent . $this->rawText($d->raw);
        }
        $close = '</' . preg_split('/\s/', $d->tag)[0] . '>';
        if ($d->type === 'group') {
            $kids = implode("\n", array_map(fn(Definition $c) => $this->node($c, $indent . '  '), $d->children));
            $extras = $this->attrs($d);
            $head = $extras === [] ? '' : "$indent  " . $this->token(['type' => 'group'] + $extras) . "\n";
            return "$indent<{$d->tag}>\n$head$kids\n$indent$close";
        }
        return $indent . "<{$d->tag}>" . $this->inner($d) . $close;
    }

    /** Whole fragment as written when the text view reads it back as the same single raw field, else a {raw="…"} token. */
    private function rawText(string $raw): string
    {
        [$defs, $errors] = $this->parser->parseText($raw, 'xml');
        return !$errors && count($defs) === 1 && $defs[0]->type === 'raw' && $defs[0]->raw === $raw ? $raw : $this->rawToken($raw);
    }

    private function rawToken(string $raw): string
    {
        return '{raw="' . $this->esc($raw) . '"}';
    }

    /** What stands between <tag> and </tag>, or after "=" in CSV. */
    private function inner(Definition $d): string
    {
        $plain = $d->type === 'static' && $d->source['kind'] === 'static' && $this->attrs($d) === [] && $d->prefix === '' && $d->suffix === '';
        if ($plain) {
            return $this->text($d->source['code']);
        }
        $a = ($d->type !== 'field' ? ['type' => $d->type] : []) + ['source' => $d->source['kind'] . '|' . $d->source['code']] + $this->attrs($d);
        return $this->text($d->prefix) . $this->token($a) . $this->text($d->suffix);
    }

    /** @return array<string, string> the settings that differ from the defaults  */
    private function attrs(Definition $d): array
    {
        $a = [];
        if ($d->type === 'group' && $d->source !== ['kind' => 'attribute', 'code' => '']) {
            $a['source'] = $d->source['kind'] . '|' . $d->source['code'];
        }
        if ($d->modifiers) {
            $a['modify'] = implode('|', array_map(static fn(string $m) => str_replace(['\\', '|'], ['\\\\', '\\|'], $m), $d->modifiers));
        }
        $d->parent !== 'no' && $a['parent'] = $d->parent;
        $d->optional && $a['optional'] = 'yes';
        $d->cdata && $a['cdata'] = 'yes';
        if ($d->repeat !== self::DEFAULT_REPEAT) {
            $a['from'] = $d->repeat['from'];
            $a['max'] = (string)$d->repeat['max'];
        }
        return $a;
    }

    private function token(array $attrs): string
    {
        $pairs = [];
        foreach ($attrs as $k => $v) {
            $pairs[] = $k . '="' . $this->esc((string)$v) . '"';
        }
        return '{' . implode(' ', $pairs) . '}';
    }

    private function esc(string $v): string
    {
        return str_replace(['\\', '"', "\n", "\r"], ['\\\\', '\\"', '\\n', '\\r'], $v);
    }

    /** Entities for < > &, and for a "{" that would start a placeholder, so plain text can never look like one. */
    private function text(string $v): string
    {
        return preg_replace('/\{(?=(?:attribute|source|type|raw)=")/', '&#123;', htmlspecialchars($v, ENT_XML1 | ENT_NOQUOTES, 'UTF-8'));
    }
}
