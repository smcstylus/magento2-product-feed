<?php
/**
 * SMCstylus_ProductFeed – Amasty import report.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Import\Amasty;

class Report
{
    public const KINDS = ['imported' => 'imported 1:1', 'adapted' => 'adapted', 'none' => 'NO EQUIVALENT', 'correct' => 'TO CORRECT'];

    /** @var bool false when the Amasty tables are not there */
    public bool $available = true;
    public bool $dryRun = false;
    /** @var string name of the plugin the profiles come from, for the headings */
    public string $source = 'Amasty';
    /** @var bool only the calculated fields were imported (no profiles in this report) */
    public bool $calculatedOnly = false;

    /** @var array<int, array{amasty_id: int, name: string, filename: string, action: string, feed_id: ?int, imported: string[], adapted: string[], none: string[], correct: string[]}> keyed by Amasty id */
    public array $feeds = [];

    /** @var string[] lines about things that are not per feed (category sets, calculated fields) */
    public array $notes = [];

    public function feed(int $amastyId, string $name, string $filename): array
    {
        return $this->feeds[$amastyId] ??= [
            'amasty_id' => $amastyId, 'name' => $name, 'filename' => $filename, 'action' => '', 'feed_id' => null,
            'imported' => [], 'adapted' => [], 'none' => [], 'correct' => [],
        ];
    }

    public function add(int $amastyId, string $kind, string $text): void
    {
        if (!in_array($text, $this->feeds[$amastyId][$kind], true)) {
            $this->feeds[$amastyId][$kind][] = $text;
        }
    }

    public function setAction(int $amastyId, string $action, ?int $feedId = null): void
    {
        $this->feeds[$amastyId]['action'] = $action;
        $this->feeds[$amastyId]['feed_id'] = $feedId;
    }

    public function count(string $action): int
    {
        return count(array_filter($this->feeds, static fn(array $f) => $f['action'] === $action));
    }

    public function text(): string
    {
        if (!$this->available) {
            return "{$this->source} feed table not found; nothing to import.\n";
        }
        if ($this->calculatedOnly) {
            return sprintf("Amasty calculated fields import%s\n", $this->dryRun ? ' (dry run, nothing written)' : '') . implode("\n", $this->notes) . "\n";
        }
        $out = sprintf("{$this->source} import %s: %d profiles\n", $this->dryRun ? '(dry run, nothing written)' : '', count($this->feeds));
        foreach ($this->feeds as $f) {
            $out .= sprintf("\n[%d] %s -> %s%s\n", $f['amasty_id'], $f['name'], $f['filename'], $f['feed_id'] ? ' (feed ' . $f['feed_id'] . ')' : '');
            $out .= '  ' . $f['action'] . "\n";
            foreach (self::KINDS as $kind => $label) {
                foreach ($f[$kind] as $line) {
                    $out .= sprintf("  %-14s %s\n", $label, $line);
                }
            }
        }
        foreach ($this->notes as $line) {
            $out .= "\n" . $line;
        }
        $none = array_sum(array_map(static fn(array $f) => count($f['none']), $this->feeds));
        $fix = array_sum(array_map(static fn(array $f) => count($f['correct']), $this->feeds));
        return $out . sprintf("\n\nTotal: %d profiles, %d items with no equivalent, %d to correct.\n", count($this->feeds), $none, $fix);
    }
}
