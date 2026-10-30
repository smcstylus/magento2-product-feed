<?php
/**
 * SMCstylus_ProductFeed – Feed field definition.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Field;

class Definition
{
    public const TYPES = ['field', 'static', 'group', 'repeat', 'raw'];
    public const SOURCE_KINDS = ['attribute', 'static', 'computed', 'calculated'];
    public const PARENT = ['no', 'yes', 'if_empty'];
    public const REPEAT_FROM = ['gallery', 'list'];

    /**
     * @param array{kind: string, code: string} $source
     * @param string[] $modifiers Amasty syntax: name[:arg[^arg2]]
     * @param self[] $children
     * @param array{from: string, max: int} $repeat
     */
    public function __construct(
        public readonly string $type,
        public readonly string $tag,
        public readonly array $source,
        public readonly array $modifiers,
        public readonly string $parent,
        public readonly string $prefix,
        public readonly string $suffix,
        public readonly bool $cdata,
        public readonly bool $optional,
        public readonly array $children,
        public readonly array $repeat,
        public readonly string $raw
    ) {
    }

    public static function fromArray(array $d): self
    {
        return new self(
            (string)($d['type'] ?? 'field'),
            (string)($d['tag'] ?? ''),
            ['kind' => (string)($d['source']['kind'] ?? 'attribute'), 'code' => (string)($d['source']['code'] ?? '')],
            array_map('strval', array_values((array)($d['modifiers'] ?? []))),
            (string)($d['parent'] ?? 'no'),
            (string)($d['prefix'] ?? ''),
            (string)($d['suffix'] ?? ''),
            (bool)($d['cdata'] ?? false),
            (bool)($d['optional'] ?? false),
            array_map([self::class, 'fromArray'], array_values((array)($d['children'] ?? []))),
            ['from' => (string)($d['repeat']['from'] ?? 'gallery'), 'max' => (int)($d['repeat']['max'] ?? 1)],
            (string)($d['raw'] ?? '')
        );
    }

    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'tag' => $this->tag,
            'source' => $this->source,
            'modifiers' => $this->modifiers,
            'parent' => $this->parent,
            'prefix' => $this->prefix,
            'suffix' => $this->suffix,
            'cdata' => $this->cdata,
            'optional' => $this->optional,
            'children' => array_map(static fn(self $c) => $c->toArray(), $this->children),
            'repeat' => $this->repeat,
            'raw' => $this->raw,
        ];
    }
}
