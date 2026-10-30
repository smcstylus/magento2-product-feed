<?php
/**
 * SMCstylus_ProductFeed – Google taxonomy download.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Taxonomy;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\Exception\LocalizedException;

/** Fetches Google's product taxonomy files from google.com; they are never shipped with the module. */
class Downloader
{
    /** ro-RO is tried too and kept only if Google serves it. */
    public const LOCALES = ['en-US', 'de-DE', 'fr-FR', 'it-IT', 'es-ES', 'nl-NL', 'en-GB', 'en-AU', 'ro-RO'];
    /** A taxonomy file is about 0.6 MB; anything over this is not one. */
    public const MAX_BYTES = 5 * 1024 * 1024;
    private const URL = 'https://www.google.com/basepages/producttype/taxonomy-with-ids.%s.txt';

    public function __construct(
        private readonly Curl $curl,
        private readonly Index $index,
        private readonly CacheInterface $cache
    ) {
    }

    public function dir(): string
    {
        return BP . '/var/smcstylus/product-feed/taxonomy';
    }

    public function url(string $locale): string
    {
        return sprintf(self::URL, $locale);
    }

    /**
     * Downloads the given locales (all if none); a failure keeps the old file of that locale.
     *
     * @param string[]|null $locales
     * @return array<string, array{ok: bool, message: string}>
     */
    public function update(?array $locales = null): array
    {
        $out = [];
        foreach ($locales ?: self::LOCALES as $locale) {
            try {
                if (!in_array($locale, self::LOCALES, true)) {
                    throw new LocalizedException(__('Unknown locale %1.', $locale));
                }
                $this->curl->setOptions([
                    CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 10,
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_MAXFILESIZE => self::MAX_BYTES,
                ]);
                $this->curl->get($this->url($locale));
                if ($this->curl->getStatus() !== 200) {
                    throw new LocalizedException(__('Google answered HTTP %1.', $this->curl->getStatus()));
                }
                $out[$locale] = ['ok' => true, 'message' => (string)__('%1 categories', $this->store($locale, $this->curl->getBody()))];
            } catch (\Throwable $e) {
                $out[$locale] = ['ok' => false, 'message' => (string)__('Not updated, the old file is kept: %1', $e->getMessage())];
            }
        }
        return $out;
    }

    /** Validates and writes the file (temp, then rename). Returns the number of categories. */
    public function store(string $locale, string $body): int
    {
        if (!preg_match('/^[a-z]{2}-[A-Z]{2}$/', $locale)) {
            throw new LocalizedException(__('Unknown locale %1.', $locale));
        }
        if (strlen($body) > self::MAX_BYTES) {
            throw new LocalizedException(__('The answer is too big to be a Google taxonomy file.'));
        }
        $entries = $this->index->parse($body);
        if ($entries === null) {
            throw new LocalizedException(__('The answer is not a Google taxonomy file.'));
        }
        $dir = $this->dir();
        is_dir($dir) || @mkdir($dir, 0775, true);
        $tmp = "$dir/$locale.txt.tmp" . getmypid();
        if (file_put_contents($tmp, $body) === false || !rename($tmp, "$dir/$locale.txt")) {
            @unlink($tmp);
            throw new LocalizedException(__('The file could not be written to var/smcstylus/product-feed/taxonomy.'));
        }
        $this->cache->clean([Index::CACHE_TAG]);
        return count($entries);
    }
}
