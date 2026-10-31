<?php
/**
 * SMCstylus_ProductFeed – Amasty importer.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Import\Amasty;

use Magento\Framework\App\ResourceConnection;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\ProductFeed\Model\Calculated\Repository as Calculated;
use SMCstylus\ProductFeed\Model\Feed;
use SMCstylus\ProductFeed\Model\FeedFactory;
use SMCstylus\ProductFeed\Model\FeedRepository;
use SMCstylus\ProductFeed\Model\Field\Schema;

/**
 * Reads the Amasty Feed profiles and creates ours. Amasty's tables and files are only read.
 * A profile already imported (settings.import.amasty_id) is skipped, or with $replace refreshed in place: content, format,
 * conditions, analytics and delivery come from Amasty again; file name, token, mode, schedule and active flag stay.
 */
class Importer
{
    private const DELIMITERS = ['comma' => ',', 'semicolon' => ';', 'pipe' => '|', 'tab' => "\t"];
    private const ENCLOSURES = ['double_quote' => '"', 'quote' => "'", 'space' => ' ', 'none' => 'none'];
    private const DECIMALS = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4];
    private const SEPARATORS = ['dot' => '.', 'comma' => ',', 'space' => ' ', 'empty' => ''];

    public function __construct(
        private readonly Reader $reader,
        private readonly TemplateParser $parser,
        private readonly ConditionMapper $conditions,
        private readonly FeedRepository $feeds,
        private readonly FeedFactory $feedFactory,
        private readonly ResourceConnection $resource,
        private readonly EncryptorInterface $encryptor,
        private readonly EavConfig $eav,
        private readonly Calculated $calculated,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /** @param string|null $globalSet code of an Amasty category mapping set to copy as the global map */
    public function run(bool $dryRun, bool $replace = false, ?string $globalSet = null): Report
    {
        $report = new Report();
        $report->dryRun = $dryRun;
        if (!$this->reader->isAvailable()) {
            $report->available = false;
            return $report;
        }
        $imported = [];
        $used = [];
        foreach ($this->feeds->listAll() as $f) {
            $used[strtolower($f->getFilename())] = true;
            if (($id = (int)($f->getSettings('import')['amasty_id'] ?? 0)) > 0) {
                $imported[$id] = $f;
            }
        }
        $sets = $this->reader->categorySets();
        $setByCode = array_column($sets, null, 'code');
        $setUse = [];
        $copied = [];
        $profiles = $this->reader->profiles();
        foreach ($profiles as $id => $p) {
            preg_match_all('/mapped_category(?:_path)?\|([A-Za-z0-9_]+)/', (string)$p['xml_content'] . (string)$p['csv_field'], $mm);
            foreach (array_unique($mm[1]) as $code) {
                $setUse[$code][] = $id;
            }
        }
        foreach ($profiles as $id => $p) {
            $report->feed($id, (string)$p['name'], (string)$p['filename']);
            $existing = $imported[$id] ?? null;
            if ($existing && !$replace) {
                $report->setAction($id, 'already imported as feed ' . $existing->getId() . '; skipped (use --replace to update it)', (int)$existing->getId());
                continue;
            }
            $filename = $this->filename($p, $existing, $used, $report);
            $built = $this->build($p, $filename, $report, $existing);
            if ($existing) {
                $report->add($id, 'imported', 'kept as they are (decided by you after the import): file name, token, mode, schedule, active flag');
            }
            foreach ($this->parser->categorySets() as $code) {
                $report->add($id, isset($setByCode[$code]) ? 'imported' : 'none',
                    isset($setByCode[$code]) ? "category mapping set '$code' (" . count($this->reader->categoryMappings((int)$setByCode[$code]['feed_category_id'])) . ' rows) copied to this feed' : "category mapping set '$code' does not exist");
            }
            $used[strtolower($filename)] = true;
            if ($dryRun) {
                $report->setAction($id, ($existing ? 'would update feed ' . $existing->getId() : 'would create'), $existing ? (int)$existing->getId() : null);
                continue;
            }
            $feed = $this->save($built, $existing);
            foreach (array_unique($this->parser->categorySets()) as $code) {
                if (isset($setByCode[$code])) {
                    $this->copySet((int)$setByCode[$code]['feed_category_id'], (int)$feed->getId());
                    $copied[$code][] = $id;
                }
            }
            $report->setAction($id, ($existing ? 'updated' : 'created') . ' as feed ' . $feed->getId(), (int)$feed->getId());
        }
        $this->categoryNotes($report, $sets, $setUse, $copied, $globalSet, $dryRun, $replace);
        array_push($report->notes, ...$this->importCalculated($dryRun, $replace)->notes);
        return $report;
    }

    /**
     * Amasty's custom fields ("condition-based attributes") become calculated fields with the same code, so imported feeds
     * that point at them resolve. One condition row of Amasty is one rule; an open last row is the default.
     */
    public function importCalculated(bool $dryRun, bool $replace = false): Report
    {
        $report = new Report();
        $report->dryRun = $dryRun;
        $report->calculatedOnly = true;
        if (!$this->reader->isAvailable()) {
            $report->available = false;
            return $report;
        }
        $fields = $this->reader->calculatedFields();
        $report->notes[] = $fields
            ? 'Calculated fields (amasty_feed_field): ' . count($fields) . ' found.'
            : 'Calculated fields (amasty_feed_field): none in Amasty.';
        foreach ($fields as $f) {
            $code = $f['code'];
            $notes = [];
            if (!preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $code)) {
                $report->notes[] = "  [$code] TO CORRECT  the code is not 1-64 letters, digits, . _ -; not imported";
                continue;
            }
            $rules = $this->calculatedRules($f['conditions'], $notes);
            $existing = $this->calculated->get($code);
            if ($existing && !$replace) {
                $action = 'already exists; skipped (use --replace to update it)';
            } elseif ($dryRun) {
                $action = $existing ? 'would update' : 'would create';
            } else {
                $this->calculated->save($existing ? $existing['field_id'] : null, $code, $f['name'] !== '' ? $f['name'] : $code, $rules);
                $action = $existing ? 'updated' : 'created';
            }
            $report->notes[] = sprintf('  [%s] %s: %s, %d rule(s)%s', $code, $f['name'], $action, count($rules['rules']), $rules['default'] ? ' + default' : '');
            foreach ($notes as [$kind, $text]) {
                $report->notes[] = sprintf('      %-14s %s', Report::KINDS[$kind], $text);
            }
        }
        return $report;
    }

    /**
     * @param array[] $rows condition rows of one Amasty field
     * @param array<int, array{0: string, 1: string}> $notes
     * @return array{rules: array, default: ?array}
     */
    private function calculatedRules(array $rows, array &$notes): array
    {
        $rules = [];
        $default = null;
        foreach (array_values($rows) as $i => $row) {
            $mapped = $this->conditions->map((string)($row['conditions_serialized'] ?? ''));
            foreach ($this->conditions->problems() as $p) {
                $notes[] = ['none', "row " . ($i + 1) . ": $p left out"];
            }
            $value = $this->calculatedValue((array)json_decode((string)($row['result_serialized'] ?? ''), true), $notes);
            if ($mapped['tree'] === null && $i === count($rows) - 1) {
                $default = $value;
            } else {
                $rules[] = ['conditions' => $mapped['tree'] ?? [], 'value' => $value];
            }
        }
        return ['rules' => $rules, 'default' => $default];
    }

    /** @param array<int, array{0: string, 1: string}> $notes */
    private function calculatedValue(array $result, array &$notes): array
    {
        $attribute = (string)($result['attribute'] ?? '');
        $modify = (string)($result['modify'] ?? '');
        if ((string)($result['merged_text'] ?? '') !== '') {
            $text = (string)preg_replace_callback('/\{([^{}]*)\}/', function (array $m) use (&$notes): string {
                [$type, $code] = array_pad(explode('|', $m[1]), 2, '');
                $map = $this->parser->mapAttribute("$type|$code");
                if ($map === null || $map[0] === 'calculated') {
                    $notes[] = ['none', "merged text {$m[0]} has no equivalent; written empty"];
                    return '';
                }
                return $map[0] === 'computed' ? '{computed:' . $map[1] . '}' : '{' . $map[1] . '}';
            }, (string)$result['merged_text']);
            return ['kind' => 'merged', 'text' => $text];
        }
        if ($attribute === '') {
            return ['kind' => 'static', 'text' => $modify];
        }
        if ($attribute === 'quantity_and_stock_status') {
            $notes[] = ['adapted', 'attribute quantity_and_stock_status read as the computed quantity'];
            return ['kind' => 'computed', 'code' => 'qty'];
        }
        return ['kind' => 'attribute', 'code' => $attribute] + ($modify !== '' ? ['modify' => $modify] : []);
    }

    /** @return array{0: array, 1: array<int, array{0: string, 1: string}>} */
    public function schedule(array $rows): array
    {
        $notes = [];
        $days = [];
        $times = [];
        $pairs = [];
        foreach ($rows as $r) {
            if ($r['cron_day'] === null || $r['cron_time'] === null) {
                continue;
            }
            $minutes = (int)$r['cron_time'];
            if ($minutes < 0 || $minutes >= 1440) {
                $notes[] = ['adapted', "schedule time $minutes minutes is outside a day; left out"];
                continue;
            }
            $dayList = (int)$r['cron_day'] === 7 ? [0, 1, 2, 3, 4, 5, 6] : [(int)$r['cron_day']];
            $time = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
            $times[$time] = true;
            foreach ($dayList as $d) {
                $days[$d] = true;
                $pairs[$d . ' ' . $time] = true;
            }
        }
        $days = array_keys($days);
        sort($days);
        $times = array_keys($times);
        sort($times);
        if (count($pairs) !== count($days) * count($times)) {
            $notes[] = ['adapted', 'the Amasty day/time rows are not every day x every time; the schedule runs the full grid of days x times'];
        }
        return [['days' => $days, 'times' => $times], $notes];
    }

    /** @return array{0: array, 1: array<int, array{0: string, 1: string}>} */
    public function delivery(array $p): array
    {
        $notes = [];
        $enabled = (int)($p['delivery_enabled'] ?? 0) === 1;
        $host = (string)($p['delivery_host'] ?? '');
        $port = null;
        if (preg_match('/^(.*):(\d+)$/', $host, $m)) {
            [$host, $port] = [$m[1], (int)$m[2]];
        }
        $type = in_array($p['delivery_type'] ?? '', ['ftp', 'sftp'], true) ? (string)$p['delivery_type'] : 'ftp';
        $plain = '';
        $cipher = (string)($p['delivery_password'] ?? '');
        if ($cipher !== '') {
            // Magento's decrypt gives garbage for text that was never encrypted, so the stored format is checked first
            $plain = preg_match('/^\d+:\d+:/', $cipher) ? (string)$this->encryptor->decrypt($cipher) : '';
            if ($plain === '') {
                $notes[] = ['none', 'the FTP password could not be decrypted; enter it again'];
            }
        }
        // never active after an import: a copy on stage must not upload to the production server
        $d = ['type' => 'none', 'host' => $host, 'user' => (string)($p['delivery_user'] ?? ''),
            'password' => $plain === '' ? '' : $this->encryptor->encrypt($plain), 'path' => (string)($p['delivery_path'] ?? ''),
            'passive' => (bool)($p['delivery_passive_mode'] ?? false)];
        if ($port !== null) {
            $d['port'] = $port;
        }
        if ($host !== '') {
            $d['saved_type'] = $type;
        }
        $enabled && $notes[] = ['correct', 'FTP delivery imported disabled — enable it after checking host/credentials'];
        return [$d, $notes];
    }

    /** Names the file the way FeedRepository accepts it: spaces and other unsafe characters become '-'. */
    private function filename(array $p, ?Feed $existing, array $used, Report $report): string
    {
        $id = (int)$p['entity_id'];
        $orig = (string)$p['filename'];
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', trim($orig)) ?? '';
        $name = ltrim($name, '.-_');
        $name = substr($name === '' ? 'feed-' . $id : $name, 0, 201);
        $own = $existing ? strtolower($existing->getFilename()) : null;
        if (isset($used[strtolower($name)]) && strtolower($name) !== $own) {
            $name = substr($name, 0, 190) . '-amasty' . $id;
        }
        if ($name !== $orig) {
            $report->add($id, 'adapted', "file name \"$orig\" renamed to \"$name\" (allowed characters: letters, digits, . _ -)");
        }
        return $name;
    }

    /** @return array{data: array, settings: array, fields: array, id: int} */
    private function build(array $p, string $filename, Report $report, ?Feed $existing): array
    {
        $id = (int)$p['entity_id'];
        $format = in_array($p['feed_type'], ['csv', 'txt', 'xml'], true) ? (string)$p['feed_type'] : 'csv';
        $dateFormat = (string)($p['format_date'] ?: 'Y-m-d');
        $content = ['item_tag' => ''];
        if ($format === 'xml') {
            $defs = $this->parser->parse((string)$p['xml_content'], $dateFormat);
            $content = ['item_tag' => (string)$p['xml_item'], 'header' => str_replace('{{DATE}}', '{{date}}', (string)$p['xml_header']),
                'footer' => (string)$p['xml_footer']];
            $kinds = $this->kinds($defs);
            $report->add($id, 'imported', sprintf('XML template: %d top-level entries (%s)', count($defs), $kinds));
            if (str_contains((string)$p['xml_header'], '{{DATE}}')) {
                $report->add($id, 'adapted', 'header {{DATE}} becomes {{date}} (UTC "Y-m-d H:i:s"; Amasty wrote the server time "Y-m-d H:i")');
            }
        } else {
            $fields = json_decode((string)$p['csv_field'], true);
            $defs = $this->parser->parseCsv(is_array($fields) ? array_values($fields) : [], $dateFormat);
            $content = ['delimiter' => self::DELIMITERS[$p['csv_delimiter'] ?? ''] ?? ',', 'enclosure' => self::ENCLOSURES[$p['csv_enclosure'] ?? ''] ?? '"',
                'header' => (int)$p['csv_column_name'] === 1];
            $report->add($id, 'imported', sprintf('%d CSV columns, delimiter %s, enclosure %s, column names %s',
                count($defs), $p['csv_delimiter'] ?: 'comma', $p['csv_enclosure'] ?: 'double_quote', $content['header'] ? 'on' : 'off'));
            if (trim((string)$p['csv_header']) !== '') {
                $content['pre_header'] = (string)$p['csv_header'];
                $report->add($id, 'none', 'the free-text line before the CSV header is stored (content.pre_header) but the CSV writer does not write it');
            }
        }
        foreach ($this->parser->notes() as [$kind, $text]) {
            $report->add($id, $kind, $text);
        }
        $fields = $this->multiselect(array_map(static fn($d) => $d->toArray(), $defs), $report, $id);
        foreach (Schema::validate($fields) as $error) {
            $report->add($id, 'none', 'invalid after import: ' . $error);
        }
        $content['fields'] = $fields;

        $quick = ['enabled' => (bool)$p['exclude_disabled'], 'visible' => (bool)$p['exclude_not_visible'],
            'in_stock' => (bool)$p['exclude_out_of_stock'], 'exclude_disabled_parent' => (bool)$p['exclude_disabled'] && (bool)$p['exclude_subdisabled']];
        if ($p['exclude_subdisabled'] && !$p['exclude_disabled']) {
            $report->add($id, 'adapted', 'Amasty ignores "exclude children of disabled parents" unless "exclude disabled" is on; it stays off here too');
        }
        $mapped = $this->conditions->map((string)$p['conditions_serialized']);
        $conditions = ['quick' => $quick] + ($mapped['tree'] ? ['rules' => $mapped['tree']] : []);
        foreach ($this->conditions->problems() as $problem) {
            $report->add($id, 'none', 'condition not imported: ' . $problem);
        }
        $report->add($id, 'imported', sprintf('conditions: %d rule(s), quick filters %s', $mapped['count'],
            implode(', ', array_keys(array_filter($quick))) ?: 'none'));
        if ((string)$p['parent_priority'] !== '') {
            $report->add($id, 'none', 'parent priority "' . $p['parent_priority'] . '" has no equivalent');
        }

        [$schedule, $scheduleNotes] = $this->schedule($this->reader->schedule($id));
        [$delivery, $deliveryNotes] = $this->delivery($p);
        foreach (array_merge($scheduleNotes, $deliveryNotes) as [$kind, $text]) {
            $report->add($id, $kind, $text);
        }
        $mode = $p['execute_mode'] === 'schedule' ? 'auto' : 'manual';
        if ((int)$p['store_id'] === 0) {
            // Amasty's "all store views" has no equivalent here: a feed needs one store view
            $p['store_id'] = (int)$this->storeManager->getDefaultStoreView()->getId();
            $report->add($id, 'adapted', 'store 0 (all) in Amasty; the default store view ' . $p['store_id'] . ' is used');
        }
        $report->add($id, 'imported', 'mode ' . $mode . ', ' . ((int)$p['is_active'] ? 'active' : 'inactive') . ', store ' . (int)$p['store_id']
            . ($schedule['days'] ? ', schedule days ' . implode(',', $schedule['days']) . ' at ' . implode(',', $schedule['times']) : ''));
        $report->add($id, 'imported', 'FTP: ' . (isset($delivery['saved_type']) ? 'disabled, was ' . $delivery['saved_type'] . ' ' . $delivery['host'] : 'not enabled')
            . ($delivery['password'] !== '' ? ' (password decrypted and encrypted again)' : ''));

        $priceFormat = ['currency' => (string)$p['format_price_currency'], 'currency_show' => (bool)$p['format_price_currency_show'],
            'decimals' => self::DECIMALS[$p['format_price_decimals']] ?? 2, 'decimal_point' => self::SEPARATORS[$p['format_price_decimal_point']] ?? '.',
            'thousands' => self::SEPARATORS[$p['format_price_thousands_separator']] ?? ',', 'date' => $dateFormat];
        $report->add($id, 'imported', sprintf('price format %d decimals, "%s" point, "%s" thousands, currency %s%s; date %s',
            $priceFormat['decimals'], $priceFormat['decimal_point'], $priceFormat['thousands'], $priceFormat['currency'] ?: '-', $priceFormat['currency_show'] ? ' shown' : ' hidden', $dateFormat));
        $utm = array_filter(['source' => $p['utm_source'], 'medium' => $p['utm_medium'], 'term' => $p['utm_term'],
            'content' => $p['utm_content'], 'campaign' => $p['utm_campaign']], static fn($v) => (string)$v !== '');
        if ($utm) {
            $report->add($id, 'adapted', 'UTM parameters (' . implode(', ', array_keys($utm)) . ') are stored in the Analytics settings and appended to the URL sources');
        }
        $channelNote = $format === 'xml' ? 'channel custom (Amasty has no channel; the channel safety rules are not applied until you pick Google)' : 'channel custom';
        $report->add($id, 'imported', $channelNote);

        $settings = [
            'general' => ['compress' => ($p['compress'] ?? '') === '' ? 'none' : (string)$p['compress']],
            'content' => $content,
            'conditions' => $conditions,
            'format' => $priceFormat,
            'analytics' => $utm,
            'delivery' => $delivery,
            'import' => ['amasty_id' => $id, 'source' => 'amasty', 'imported_at' => gmdate('Y-m-d H:i:s'), 'filename' => (string)$p['filename'],
                'is_template' => (bool)$p['is_template'], 'generated_at' => $p['generated_at'], 'generation_type' => (string)$p['generation_type']],
        ];
        return ['id' => $id, 'fields' => $fields, 'settings' => $settings, 'data' => [
            'name' => (string)$p['name'], 'filename' => $filename, 'is_active' => (int)$p['is_active'], 'store_id' => (int)$p['store_id'],
            'channel' => 'custom', 'format' => $format, 'mode' => $mode, 'schedule' => $schedule,
        ]];
    }

    private function save(array $built, ?Feed $existing): Feed
    {
        $feed = $existing ?? $this->feedFactory->create();
        $settings = $built['settings'];
        if ($existing) {
            // runtime state of the feed in this module survives an update
            foreach (['state'] as $keep) {
                if ($existing->getSettings($keep)) {
                    $settings[$keep] = $existing->getSettings($keep);
                }
            }
            if (($hostKey = $existing->getSettings('delivery')['host_key'] ?? '') !== '') {
                $settings['delivery']['host_key'] = $hostKey;
            }
            // a password set in this module is not wiped by an Amasty profile that has none (or an unreadable one)
            if (($settings['delivery']['password'] ?? '') === '' && ($existing->getSettings('delivery')['password'] ?? '') !== '') {
                $settings['delivery']['password'] = $existing->getSettings('delivery')['password'];
            }
            // filename, token, mode, schedule and active flag are decided by the user after the import; so are the
            // other general options (only the compression comes from Amasty)
            $settings['general'] = ['compress' => $settings['general']['compress']] + $existing->getSettings('general');
            $built['data'] = array_diff_key($built['data'], array_flip(['filename', 'mode', 'schedule', 'is_active']));
        } else {
            $feed->setData('safety', []);
            if ($built['data']['mode'] === 'auto') {
                // a new auto feed would otherwise fire the latest slot of the past week at once
                $feed->setData('last_slot_at', gmdate('Y-m-d H:i:s'));
            }
        }
        $feed->addData($built['data']);
        $feed->setData('settings', $settings);
        return $this->feeds->save($feed);
    }

    private function copySet(int $setId, int $feedId): void
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName('smcstylus_product_feed_category_map');
        $db->beginTransaction();
        try {
            $db->delete($table, ['feed_id = ?' => $feedId]);
            $this->insertMappings($setId, $feedId, false);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    private function insertMappings(int $setId, ?int $feedId, bool $skipExisting): int
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName('smcstylus_product_feed_category_map');
        $n = 0;
        foreach ($this->reader->categoryMappings($setId) as $m) {
            if ($skipExisting && (int)$db->fetchOne("SELECT COUNT(*) FROM $table WHERE feed_id IS NULL AND category_id = ?", [(int)$m['category_id']]) > 0) {
                continue;
            }
            $var = trim((string)($m['variable'] ?? ''));
            $db->insert($table, ['feed_id' => $feedId, 'category_id' => (int)$m['category_id'], 'target_path' => $var,
                'target_id' => $var !== '' && ctype_digit($var) ? $var : null, 'skip' => (int)$m['skip']]);
            $n++;
        }
        return $n;
    }

    /** @param array[] $sets */
    private function categoryNotes(Report $report, array $sets, array $setUse, array $copied, ?string $globalSet, bool $dryRun, bool $replace): void
    {
        foreach ($sets as $set) {
            $rows = $this->reader->categoryMappings((int)$set['feed_category_id']);
            $mapped = count(array_filter($rows, static fn($r) => !(int)$r['skip'] && trim((string)$r['variable']) !== ''));
            $head = sprintf("Category mapping set '%s' (%s): %d categories, %d mapped, %d skipped", $set['code'], $set['name'], count($rows), $mapped,
                count(array_filter($rows, static fn($r) => (int)$r['skip'])));
            if (!empty($copied[$set['code']])) {
                $report->notes[] = $head . '; copied to the feeds of Amasty profiles ' . implode(', ', $copied[$set['code']]) . '.';
            } elseif (!empty($setUse[$set['code']])) {
                $report->notes[] = $head . '; used by Amasty profiles ' . implode(', ', $setUse[$set['code']]) . ($dryRun ? ' (a real run copies it to their feeds).' : ', which were already imported; --replace copies it to their feeds.');
            } elseif ($globalSet !== null && $globalSet === $set['code']) {
                if ($dryRun) {
                    $report->notes[] = $head . '; would be copied as the global map.';
                    continue;
                }
                if ($replace) {
                    $ids = array_map(static fn($r) => (int)$r['category_id'], $this->reader->categoryMappings((int)$set['feed_category_id']));
                    $this->resource->getConnection()->delete($this->resource->getTableName('smcstylus_product_feed_category_map'),
                        ['feed_id IS NULL', 'category_id IN (?)' => $ids ?: [0]]);
                }
                $report->notes[] = $head . '; copied as the global map (' . $this->insertMappings((int)$set['feed_category_id'], null, true) . ' rows added).';
            } else {
                $report->notes[] = $head . "; used by no profile, not imported. Import it as the global map with --category-set={$set['code']}.";
            }
        }
        if ($globalSet !== null && !in_array($globalSet, array_column($sets, 'code'), true)) {
            $report->notes[] = "Category mapping set '$globalSet' does not exist.";
        }
    }

    private function kinds(array $defs): string
    {
        $count = [];
        foreach ($defs as $d) {
            $count[$d->type] = ($count[$d->type] ?? 0) + 1;
        }
        return implode(', ', array_map(static fn($k, $v) => "$v $k", array_keys($count), $count));
    }

    /** Amasty joins the values of a multiselect with "|" (Magento's export separator), the engine with ", ". */
    private function multiselect(array $fields, Report $report, int $id): array
    {
        foreach ($fields as &$f) {
            $f['children'] = $this->multiselect((array)($f['children'] ?? []), $report, $id);
            $code = $f['source']['code'] ?? '';
            if (($f['source']['kind'] ?? '') === 'attribute' && $code !== ''
                && $this->eav->getAttribute('catalog_product', $code)->getFrontendInput() === 'multiselect'
            ) {
                array_unshift($f['modifiers'], 'replace:, ^|');
                $report->add($id, 'adapted', "multiselect attribute $code: modifier replace:, ^| added, Amasty joins the values with \"|\", the engine with \", \"");
            }
        }
        unset($f);
        return $fields;
    }
}
