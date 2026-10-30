<?php
/**
 * SMCstylus_ProductFeed – CSV/TXT writer.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Writer;

use SMCstylus\ProductFeed\Model\Feed;

class CsvWriter implements WriterInterface
{
    /** @var resource|null */
    private $fh;
    private string $delimiter = ',';
    private string $enclosure = '"';
    private bool $header = true;
    private bool $headerDone = false;
    private bool $excelSafe = false;
    private int $rows = 0;

    public function open(string $path, Feed $feed): void
    {
        $c = $feed->getSettings('content');
        $d = (string)($c['delimiter'] ?? ',');
        $this->delimiter = in_array($d, ['\t', 'tab'], true) ? "\t" : ($d === '' ? ',' : $d[0]);
        $e = (string)($c['enclosure'] ?? '"');
        $this->enclosure = $e === '' || $e === 'none' ? '' : $e[0];
        $this->header = (bool)($c['header'] ?? true);
        $this->headerDone = false;
        $this->excelSafe = !empty($c['excel_safe']);
        $this->rows = 0;
        if (!is_dir(dirname($path))) {
            throw new \RuntimeException('Directory does not exist: ' . dirname($path));
        }
        $this->fh = @fopen($path, 'wb');
        if (!$this->fh) {
            throw new \RuntimeException('Cannot open ' . $path);
        }
        if (!empty($c['bom'])) {
            fwrite($this->fh, "\xEF\xBB\xBF");
        }
    }

    public function write(array $resolvedRow): void
    {
        $cells = [];
        $names = [];
        $this->flatten($resolvedRow, $cells, $names);
        if ($this->header && !$this->headerDone) {
            $this->put($names);
        }
        $this->headerDone = true;
        $this->put($cells);
        $this->rows++;
    }

    public function close(): void
    {
        if ($this->fh) {
            fclose($this->fh);
            $this->fh = null;
        }
    }

    public function abort(): void
    {
        $this->close();
    }

    public function count(): int
    {
        return $this->rows;
    }

    /** One column per field; groups are flattened, repeat values joined with a comma, raw fragments have no column. */
    private function flatten(array $entries, array &$cells, array &$names): void
    {
        foreach ($entries as $e) {
            $d = $e['def'];
            if ($d->type === 'raw') {
                continue;
            }
            if ($d->type === 'group') {
                $this->flatten($e['value'], $cells, $names);
                continue;
            }
            $names[] = $d->tag;
            $v = is_array($e['value']) ? implode(',', $e['value']) : $e['value'];
            // Spreadsheet formula injection guard, opt-in per feed
            $cells[] = $this->excelSafe && $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v;
        }
    }

    private function put(array $cells): void
    {
        if ($this->enclosure !== '') {
            fputcsv($this->fh, $cells, $this->delimiter, $this->enclosure, '', "\n");
            return;
        }
        $clean = array_map(fn($v) => str_replace([$this->delimiter, "\r", "\n"], ' ', (string)$v), $cells);
        fwrite($this->fh, implode($this->delimiter, $clean) . "\n");
    }
}
