<?php
/**
 * SMCstylus_ProductFeed – Google taxonomy search.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Taxonomy;

use Magento\Framework\App\CacheInterface;

/** The taxonomy of a locale in memory (cached), searched by words, ignoring case and diacritics. */
class Index
{
    public const CACHE_TAG = 'smc_product_feed_taxonomy';
    public const LIMIT = 20;

    /** @var array<string, array<int, array{id: int, path: string, n: string}>> */
    private array $loaded = [];

    public function __construct(private readonly CacheInterface $cache)
    {
    }

    /** @return array<int, string>|null id => path; null when the text is not a taxonomy file */
    public function parse(string $body): ?array
    {
        $out = [];
        foreach (preg_split('/\R/', $body) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (!preg_match('/^(\d+) - (.+)$/u', $line, $m)) {
                return null;
            }
            $out[(int)$m[1]] = $m[2];
        }
        return $out ?: null;
    }

    /** @return string[] locales whose file exists, sorted */
    public function locales(): array
    {
        $out = array_map(static fn(string $f) => basename($f, '.txt'), glob($this->dir() . '/??-??.txt') ?: []);
        sort($out);
        return $out;
    }

    /** @return array<int, array{id: int, path: string}> at most LIMIT matches, best first */
    public function search(string $locale, string $query): array
    {
        $words = array_values(array_filter(explode(' ', $this->fold($query))));
        if (!$words) {
            return [];
        }
        $hits = [];
        foreach ($this->entries($locale) as $e) {
            foreach ($words as $w) {
                if (!str_contains($e['n'], $w) && (string)$e['id'] !== $w) {
                    continue 2;
                }
            }
            // a hit in the last segment ranks above one in a parent segment, then the shorter path
            $last = substr($e['n'], (int)strrpos(' ' . $e['n'], '>'));
            $rank = 0;
            foreach ($words as $w) {
                $rank += str_contains($last, $w) ? 0 : 1000;
            }
            $hits[] = [$rank + strlen($e['n']), $e];
        }
        usort($hits, static fn($a, $b) => $a[0] <=> $b[0]);
        return array_map(
            static fn($h) => ['id' => $h[1]['id'], 'path' => $h[1]['path']],
            array_slice($hits, 0, self::LIMIT)
        );
    }

    public function byId(string $locale, int $id): ?string
    {
        foreach ($this->entries($locale) as $e) {
            if ($e['id'] === $id) {
                return $e['path'];
            }
        }
        return null;
    }

    private function dir(): string
    {
        return BP . '/var/smcstylus/product-feed/taxonomy';
    }

    private function fold(string $text): string
    {
        $text = \Transliterator::create('Any-Latin; Latin-ASCII; Lower()')?->transliterate($text) ?: mb_strtolower($text);
        return trim(preg_replace('/\s+/', ' ', $text));
    }

    private function entries(string $locale): array
    {
        if (!preg_match('/^[a-z]{2}-[A-Z]{2}$/', $locale) || !is_file($file = "{$this->dir()}/$locale.txt")) {
            return [];
        }
        $key = "smc_pf_taxonomy_{$locale}_" . filemtime($file) . "_" . filesize($file);
        if (isset($this->loaded[$key])) {
            return $this->loaded[$key];
        }
        $cached = $this->cache->load($key);
        $entries = $cached !== false ? json_decode($cached, true) : null;
        if (!is_array($entries)) {
            $entries = [];
            foreach ($this->parse((string)file_get_contents($file)) ?? [] as $id => $path) {
                $entries[] = ['id' => $id, 'path' => $path, 'n' => $this->fold($path)];
            }
            $this->cache->save(json_encode($entries), $key, [self::CACHE_TAG], null);
        }
        return $this->loaded[$key] = $entries;
    }
}
