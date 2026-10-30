<?php
/**
 * SMCstylus_ProductFeed – Safety checks.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Safety;

use SMCstylus\ProductFeed\Model\Config;
use SMCstylus\ProductFeed\Model\Feed;

class Checker
{
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * Reasons not to publish the file, empty when it is safe.
     *
     * @return string[]
     */
    public function check(Feed $feed, int $count, int $skipped, ?int $previousCount, string $tmpPath): array
    {
        return array_merge(...array_values($this->split($feed, $count, $skipped, $previousCount, $tmpPath)));
    }

    /**
     * Same checks, apart: "hard" (no products, broken file) can never be forced, "soft" (drop, missing fields) can.
     *
     * @return array{hard: string[], soft: string[]}
     */
    public function split(Feed $feed, int $count, int $skipped, ?int $previousCount, string $tmpPath): array
    {
        $errors = [];
        $hard = [];
        $safety = $feed->getSafety();
        $drop = (int)($safety['drop_percent'] ?? 0) ?: $this->config->getDropPercent();
        $missing = (int)($safety['missing_percent'] ?? 0) ?: $this->config->getMissingPercent();
        if ($count === 0) {
            $hard[] = 'The file has 0 products.';
        } elseif ($previousCount && ($previousCount - $count) * 100 > $drop * $previousCount) {
            $errors[] = sprintf('%d products against %d published before: a drop of %.1f%% (limit %d%%).',
                $count, $previousCount, ($previousCount - $count) * 100 / $previousCount, $drop);
        }
        if ($count + $skipped > 0 && $skipped * 100 > $missing * ($count + $skipped)) {
            $errors[] = sprintf('%d of %d products left out for missing required fields: %.1f%% (limit %d%%).',
                $skipped, $count + $skipped, $skipped * 100 / ($count + $skipped), $missing);
        }
        $format = $feed->getFormat() === 'xml' ? $this->xmlError($tmpPath) : $this->csvError($feed, $tmpPath);
        if ($format !== null) {
            $hard[] = $format;
        }
        return ['hard' => $hard, 'soft' => $errors];
    }

    private function xmlError(string $path): ?string
    {
        $prev = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $r = new \XMLReader();
        try {
            if (!$r->open($path)) {
                return 'The XML file cannot be opened.';
            }
            while ($r->read()) {
            }
            $e = array_values(array_filter(libxml_get_errors(), static fn($x) => $x->level >= LIBXML_ERR_ERROR));
            return $e ? 'The XML is not well-formed: ' . trim($e[0]->message) . ' (line ' . $e[0]->line . ').' : null;
        } finally {
            $r->close();
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
    }

    private function csvError(Feed $feed, string $path): ?string
    {
        $c = $feed->getSettings('content');
        $d = (string)($c['delimiter'] ?? ',');
        $delimiter = in_array($d, ['\t', 'tab'], true) ? "\t" : ($d === '' ? ',' : $d[0]);
        $e = (string)($c['enclosure'] ?? '"');
        $enclosure = $e === '' || $e === 'none' ? '' : $e[0];
        $fh = fopen($path, 'rb');
        if (!$fh) {
            return 'The file cannot be opened.';
        }
        try {
            $cols = null;
            for ($line = 1; ($cells = $enclosure === ''
                ? (($l = fgets($fh)) === false ? false : explode($delimiter, rtrim($l, "\r\n")))
                : fgetcsv($fh, 0, $delimiter, $enclosure, '')) !== false; $line++) {
                if ($cells === [null]) {
                    continue;
                }
                $cols ??= count($cells);
                if (count($cells) !== $cols) {
                    return sprintf('Row %d has %d columns, expected %d.', $line, count($cells), $cols);
                }
            }
            return null;
        } finally {
            fclose($fh);
        }
    }
}
