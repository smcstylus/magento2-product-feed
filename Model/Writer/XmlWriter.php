<?php
/**
 * SMCstylus_ProductFeed – XML writer.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Writer;

use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\ProductFeed\Model\Feed;
use SMCstylus\ProductFeed\Model\Field\Definition;

class XmlWriter implements WriterInterface
{
    private const DEFAULT_HEADER = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel>' . "\n";
    private const DEFAULT_FOOTER = '</channel></rss>' . "\n";

    private ?\XMLWriter $xml = null;
    private string $itemTag = 'item';
    private array $vars = [];
    private string $footer = '';
    private int $rows = 0;

    public function __construct(private readonly StoreManagerInterface $storeManager)
    {
    }

    public function open(string $path, Feed $feed): void
    {
        $c = $feed->getSettings('content');
        $store = $this->storeManager->getStore($feed->getStoreId());
        $this->vars = [
            '{{store_url}}' => htmlspecialchars(rtrim((string)$store->getBaseUrl(), '/'), ENT_XML1 | ENT_QUOTES, 'UTF-8'),
            '{{store_name}}' => htmlspecialchars((string)$store->getName(), ENT_XML1 | ENT_QUOTES, 'UTF-8'),
            '{{date}}' => gmdate('Y-m-d H:i:s'),
            '{{currency}}' => htmlspecialchars((string)$store->getDefaultCurrencyCode(), ENT_XML1 | ENT_QUOTES, 'UTF-8'),
        ];
        $this->itemTag = trim((string)($c['item_tag'] ?? '')) ?: 'item';
        $this->rows = 0;
        if (!is_dir(dirname($path))) {
            throw new \RuntimeException('Directory does not exist: ' . dirname($path));
        }
        $this->xml = new \XMLWriter();
        if (!@$this->xml->openUri($path)) {
            throw new \RuntimeException('Cannot open ' . $path);
        }
        $header = trim((string)($c['header'] ?? '')) !== '' ? (string)$c['header'] : self::DEFAULT_HEADER;
        $this->footer = trim((string)($c['footer'] ?? '')) !== '' ? (string)$c['footer'] : self::DEFAULT_FOOTER;
        $this->xml->writeRaw($this->replace($header));
    }

    public function write(array $resolvedRow): void
    {
        $this->start($this->itemTag);
        $this->entries($resolvedRow);
        $this->xml->endElement();
        $this->xml->writeRaw("\n");
        if (++$this->rows % 100 === 0) {
            $this->xml->flush();
        }
    }

    public function close(): void
    {
        if ($this->xml) {
            $this->xml->writeRaw($this->replace($this->footer));
            $this->xml->flush();
            $this->xml = null;
        }
    }

    public function abort(): void
    {
        if ($this->xml) {
            $this->xml->flush();
            $this->xml = null;
        }
    }

    public function count(): int
    {
        return $this->rows;
    }

    /** Opens an element; a tag may carry fixed attributes after its name (StandardPrice currency="{{currency}}"). */
    private function start(string $tag): void
    {
        [$name, $attrs] = array_pad(preg_split('/\s+/', trim($tag), 2) ?: [], 2, '');
        $this->xml->startElement($name);
        if ($attrs !== '' && preg_match_all('/([\w:.-]+)="([^"]*)"/', strtr($attrs, $this->vars), $m, PREG_SET_ORDER)) {
            foreach ($m as $a) {
                $this->xml->writeAttribute($a[1], html_entity_decode($a[2], ENT_XML1 | ENT_QUOTES, 'UTF-8'));
            }
        }
    }

    private function replace(string $s): string
    {
        return strtr($s, $this->vars);
    }

    private function entries(array $entries): void
    {
        foreach ($entries as $e) {
            $d = $e['def'];
            $v = $e['value'];
            if ($d->type === 'raw') {
                $this->xml->writeRaw($this->replace($d->raw));
            } elseif ($d->type === 'group') {
                if ($d->optional && !$this->hasContent($v)) {
                    continue;
                }
                $this->start($d->tag);
                $this->entries($v);
                $this->xml->endElement();
            } elseif ($d->type === 'repeat') {
                $max = ($d->repeat['max'] ?? 0) > 0 ? (int)$d->repeat['max'] : PHP_INT_MAX;
                foreach (array_slice((array)$v, 0, $max) as $item) {
                    $this->leaf($d, (string)$item);
                }
            } else {
                $this->leaf($d, (string)$v);
            }
        }
    }

    private function leaf(Definition $d, string $value): void
    {
        $value = $this->clean($value);
        if ($value === '' && $d->optional) {
            return;
        }
        $this->start($d->tag);
        if ($value !== '') {
            $d->cdata ? $this->xml->writeCdata(str_replace(']]>', ']]]]><![CDATA[>', $value)) : $this->xml->text($value);
        }
        $this->xml->endElement();
    }

    /** Repairs invalid UTF-8, then drops characters that XML 1.0 forbids. */
    private function clean(string $v): string
    {
        $v = mb_convert_encoding($v, 'UTF-8', 'UTF-8');
        return preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $v) ?? '';
    }

    /**
     * An optional group is written when any child that reads a product has a value; fixed text alone does not count,
     * unless the group has no other child.
     */
    private function hasContent(array $entries): bool
    {
        $dynamic = array_filter($entries, static fn(array $e) => $e['def']->type !== 'static' && $e['def']->type !== 'raw');
        foreach ($dynamic ?: $entries as $e) {
            $v = $e['value'];
            if ($e['def']->type === 'group' ? $this->hasContent($v) : (is_array($v) ? $v !== [] : $v !== '')) {
                return true;
            }
        }
        return false;
    }
}
