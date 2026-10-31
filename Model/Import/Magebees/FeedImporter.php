<?php
/**
 * SMCstylus_ProductFeed – Magebees feed import.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Import\Magebees;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\ProductFeed\Model\Feed;
use SMCstylus\ProductFeed\Model\FeedFactory;
use SMCstylus\ProductFeed\Model\FeedRepository;
use SMCstylus\ProductFeed\Model\Field\Schema;
use SMCstylus\ProductFeed\Model\Import\Amasty\Report;
use SMCstylus\ProductFeed\Model\Rule\Condition\Combine;
use SMCstylus\ProductFeed\Model\Rule\Condition\Product;

/**
 * Reads the Magebees feeds (magebees_productfeed_feed, read only) and creates ours. Content is parsed by the template
 * importer; the rest (store view, conditions, price format, schedule, FTP, file name) is mapped here.
 * A feed already imported (settings.import.magebees_id) is skipped, or with $replace refreshed in place: content, format,
 * conditions and delivery (always disabled) come from Magebees again; analytics, file name, token, mode, schedule and active flag stay.
 */
class FeedImporter
{
    private const DELIMITERS = ['comma' => ',', 'semicolon' => ';', 'pipe' => '|', 'tab' => "\t"];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly TemplateImporter $templates,
        private readonly FeedRepository $feeds,
        private readonly FeedFactory $feedFactory,
        private readonly EncryptorInterface $encryptor,
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /** @param int[]|null $ids Magebees feed ids to import, null = all */
    public function run(bool $dryRun, bool $replace = false, ?array $ids = null): Report
    {
        $report = new Report();
        $report->source = 'Magebees';
        $report->dryRun = $dryRun;
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName('magebees_productfeed_feed');
        if (!$db->isTableExists($table)) {
            $report->available = false;
            return $report;
        }
        $imported = [];
        $used = [];
        foreach ($this->feeds->listAll() as $f) {
            $used[strtolower($f->getFilename())] = true;
            if (($id = (int)($f->getSettings('import')['magebees_id'] ?? 0)) > 0) {
                $imported[$id] = $f;
            }
        }
        $select = $db->select()->from($table)->order('id');
        $ids !== null && $select->where('id IN (?)', $ids ?: [0]);
        $rows = $db->fetchAll($select);
        foreach (array_diff($ids ?? [], array_map('intval', array_column($rows, 'id'))) as $missing) {
            $report->notes[] = "Magebees feed $missing does not exist; nothing to import.";
        }
        foreach ($rows as $p) {
            $id = (int)$p['id'];
            $dl = (array)json_decode((string)$p['download_url'], true);
            $report->feed($id, (string)$p['name'], (string)($dl['feedname'] ?? ''));
            $existing = $imported[$id] ?? null;
            if ($existing && !$replace) {
                $report->setAction($id, 'already imported as feed ' . $existing->getId() . '; skipped (use --replace to update it)', (int)$existing->getId());
                continue;
            }
            $filename = $this->filename($p, $dl, $existing, $used, $report);
            $built = $this->build($p, $dl, $filename, $report);
            if ($existing) {
                $report->add($id, 'imported', 'kept as they are (decided by you after the import): file name, token, mode, schedule, active flag');
            }
            $used[strtolower($filename)] = true;
            if ($dryRun) {
                $report->setAction($id, $existing ? 'would update feed ' . $existing->getId() : 'would create', $existing ? (int)$existing->getId() : null);
                continue;
            }
            $feed = $this->save($built, $existing);
            $report->setAction($id, ($existing ? 'updated' : 'created') . ' as feed ' . $feed->getId(), (int)$feed->getId());
        }
        return $report;
    }

    /** Names the file the way FeedRepository accepts it: letters, digits and . _ - only, unique among the feeds. */
    private function filename(array $p, array $dl, ?Feed $existing, array $used, Report $report): string
    {
        $id = (int)$p['id'];
        $orig = (string)($dl['feedname'] ?? '');
        $base = $orig !== '' ? $orig : (string)$p['name'] . '.' . ($p['type'] === 'xml' ? 'xml' : 'csv');
        $name = ltrim((string)preg_replace('/[^A-Za-z0-9._-]+/', '-', trim($base)), '.-_');
        $name = substr($name === '' ? 'feed-' . $id : $name, 0, 201);
        $own = $existing ? strtolower($existing->getFilename()) : null;
        if (isset($used[strtolower($name)]) && strtolower($name) !== $own) {
            $name = substr($name, 0, 190) . '-magebees' . $id;
        }
        if ($name !== $orig) {
            $report->add($id, 'adapted', $orig === '' ? "no file name in Magebees; \"$name\" is used" : "file name \"$orig\" renamed to \"$name\" (allowed characters: letters, digits, . _ -; unique)");
        }
        return $name;
    }

    /** @return array{data: array, settings: array} */
    private function build(array $p, array $dl, string $filename, Report $report): array
    {
        $id = (int)$p['id'];
        $format = $p['type'] === 'xml' ? 'xml' : 'csv';
        $conv = $this->templates->convert(['name' => $p['name'], 'type' => $format, 'content' => $p['content']]);
        $content = $conv['template']['content'];
        $fields = $conv['template']['fields'];
        if ($format === 'csv') {
            $d = (string)(json_decode((string)$p['content'], true)['csv_delimiter'] ?? 'comma');
            $content['delimiter'] = self::DELIMITERS[$d] ?? ',';
        }
        foreach ($conv['notes'] as $note) {
            $report->add($id, preg_match('/raw fragment|no source|not readable|not known/', $note) ? 'none' : 'adapted', $note);
        }
        $content['fields'] = $fields;
        if (!$fields) {
            $report->add($id, 'none', 'the feed has no fields in Magebees (empty content); it is imported empty and cannot be generated until fields are added');
        }
        foreach (Schema::validate($fields) as $error) {
            $report->add($id, 'none', 'invalid after import: ' . $error);
        }
        $this->correctNotes($id, $fields, $report);
        $report->add($id, 'imported', $format === 'xml'
            ? sprintf('XML template: %d top-level entries, item tag "%s"', count($fields), $content['item_tag'] ?? '')
            : sprintf('%d CSV columns, delimiter %s, enclosure %s, column names %s', count($fields), $content['delimiter'], $content['enclosure'],
                !empty($content['header']) ? 'on' : 'off'));

        [$storeId, $storeNotes] = $this->store((string)$p['storeview']);
        foreach ($storeNotes as [$kind, $text]) {
            $report->add($id, $kind, $text);
        }
        [$conditions, $condNotes] = $this->conditions((string)$p['conditions_serialized']);
        foreach ($condNotes as [$kind, $text]) {
            $report->add($id, $kind, $text);
        }
        [$price, $priceNotes] = $this->priceFormat((string)$p['format_serialized'], $storeId);
        foreach ($priceNotes as [$kind, $text]) {
            $report->add($id, $kind, $text);
        }
        $mode = (int)$p['enable_schedule'] === 1 ? 'auto' : 'manual';
        [$schedule, $scheduleNotes] = $mode === 'auto' ? $this->schedule((string)$p['schedule'], $storeId) : [['days' => [], 'times' => []], []];
        foreach ($scheduleNotes as [$kind, $text]) {
            $report->add($id, $kind, $text);
        }
        if ($mode === 'auto' && !$schedule['days']) {
            $mode = 'manual';
            $report->add($id, 'adapted', 'the schedule is enabled in Magebees but has no usable days or times; mode manual');
        }
        [$delivery, $deliveryNotes] = $this->delivery((string)$p['ftp_settings']);
        foreach ($deliveryNotes as [$kind, $text]) {
            $report->add($id, $kind, $text);
        }
        $active = (string)($dl['feedstatus'] ?? '1') !== '0';
        $report->add($id, 'imported', 'mode ' . $mode . ', ' . ($active ? 'active' : 'inactive (feedstatus 0 in Magebees)') . ', store ' . $storeId
            . ($schedule['days'] ? ', schedule days ' . implode(',', $schedule['days']) . ' at ' . implode(',', $schedule['times']) : ''));
        $report->add($id, 'imported', 'FTP: ' . (isset($delivery['saved_type']) ? 'disabled, was ' . $delivery['saved_type'] . ' ' . $delivery['host'] : 'not enabled'));
        $report->add($id, 'imported', 'channel custom');
        $report->add($id, 'none', 'Magebees "last generated" (' . $p['lastgeneratedate'] . ') and the product count ' . (int)($dl['total_products'] ?? 0) . ' are statistics; not imported');

        $settings = [
            'general' => ['compress' => 'none'],
            'content' => $content,
            'conditions' => $conditions,
            'format' => $price,
            'analytics' => [],
            'delivery' => $delivery,
            'import' => ['magebees_id' => $id, 'source' => 'magebees', 'imported_at' => gmdate('Y-m-d H:i:s'), 'filename' => (string)($dl['feedname'] ?? '')],
        ];
        return ['settings' => $settings, 'data' => [
            'name' => (string)$p['name'], 'filename' => $filename, 'is_active' => $active ? 1 : 0, 'store_id' => $storeId,
            'channel' => 'custom', 'format' => $format, 'mode' => $mode, 'schedule' => $schedule,
        ]];
    }

    /** Values that Google refuses are kept as they were in Magebees and listed. */
    private function correctNotes(int $id, array $fields, Report $report): void
    {
        foreach ($fields as $f) {
            $bare = strtolower(preg_replace('/^[^:]*:/', '', (string)($f['tag'] ?? '')));
            $code = $f['source']['code'] ?? '';
            if ($bare === 'availability' && $code === 'stock_status' && !preg_grep('/^replace:/', $f['modifiers'] ?? [])) {
                $report->add($id, 'correct', "<{$f['tag']}> writes the stock status as it is (0/1 or text); Google accepts in_stock, out_of_stock, preorder, backorder");
            }
            if ($bare === 'gtin' && $code === 'sku') {
                $report->add($id, 'correct', "<{$f['tag']}> is mapped from the SKU, which is not a GTIN");
            }
            if ($bare === 'identifier_exists' && strtoupper((string)($f['source']['code'] ?? '')) === 'TRUE') {
                $report->add($id, 'correct', "<{$f['tag']}> is fixed to TRUE for every product, also those with no GTIN or MPN+brand");
            }
        }
    }

    /** @return array{0: int, 1: array<int, array{0: string, 1: string}>} */
    private function store(string $storeview): array
    {
        $notes = [];
        $list = array_values(array_filter(array_map('trim', explode(',', $storeview)), 'strlen'));
        if (count($list) > 1) {
            $notes[] = ['adapted', "Magebees lists several store views ($storeview) but writes only the first; a feed here has one store view, so $list[0] is used"];
        }
        $id = (int)($list[0] ?? 0);
        try {
            $id > 0 || throw new NoSuchEntityException(__('x'));
            $this->storeManager->getStore($id);
        } catch (NoSuchEntityException $e) {
            $id = (int)$this->storeManager->getDefaultStoreView()->getId();
            $notes[] = ['adapted', "store view \"$storeview\" does not exist here; the default store view $id is used"];
        }
        return [$id, $notes];
    }

    /**
     * Magebees filters: attribute set, product types, visibilities, status, stock (0 all, 1 in stock, 2 out of stock), categories.
     *
     * @return array{0: array, 1: array<int, array{0: string, 1: string}>}
     */
    private function conditions(string $serialized): array
    {
        $c = json_decode($serialized, true);
        $notes = [];
        $quick = ['enabled' => false, 'visible' => false, 'in_stock' => false, 'exclude_disabled_parent' => false];
        $rules = [];
        $cond = static fn(string $attr, string $op, string $value): array => ['type' => Product::class, 'attribute' => $attr, 'operator' => $op, 'value' => $value];
        $list = static fn(string $attr, array $values): array => count($values) === 1
            ? $cond($attr, '==', (string)reset($values)) : $cond($attr, '()', implode(',', $values));
        if (!is_array($c)) {
            return [['quick' => $quick], [['none', 'the filters could not be read; the feed has no conditions']]];
        }
        $set = (string)($c['attributeset'] ?? '*');
        $set !== '*' && $set !== '' && $rules[] = $cond('attribute_set_id', '==', $set);
        $types = array_map('strval', (array)($c['producttype'] ?? []));
        $types && $rules[] = $list('type_id', $types);
        $vis = array_map('strval', (array)($c['visibility'] ?? []));
        if ($vis && array_diff(['1', '2', '3', '4'], $vis)) {
            $rules[] = $list('visibility', $vis);
        }
        $status = array_map('strval', (array)($c['status'] ?? []));
        if ($status === ['1']) {
            $quick['enabled'] = true;
        } elseif ($status) {
            $rules[] = $list('status', $status);
        }
        $stock = (string)($c['stock'] ?? '0');
        if ($stock === '1') {
            $quick['in_stock'] = true;
            $notes[] = ['adapted', 'stock "in stock only": Magebees reads the legacy stock table, this module the salable stock (MSI) of the store; borderline products can differ'];
        } elseif ($stock === '2') {
            $notes[] = ['none', 'stock "out of stock only" has no equivalent here; the feed lists all stock states'];
        }
        $cats = array_values(array_filter(array_map('intval', (array)($c['categories'] ?? []))));
        $cats && $rules[] = $list('category_ids', array_map('strval', $cats));
        $out = ['quick' => $quick];
        $rules && $out['rules'] = ['type' => Combine::class, 'aggregator' => 'all', 'value' => '1', 'conditions' => $rules];
        $notes[] = ['imported', sprintf('conditions: %d rule(s), quick filters %s', count($rules), implode(', ', array_keys(array_filter($quick))) ?: 'none')];
        return [$out, $notes];
    }

    /** @return array{0: array, 1: array<int, array{0: string, 1: string}>} */
    private function priceFormat(string $serialized, int $storeId): array
    {
        $f = (array)json_decode($serialized, true);
        $notes = [];
        $codes = [];
        try {
            $codes = array_values($this->storeManager->getStore($storeId)->getAvailableCurrencyCodes());
        } catch (\Throwable $e) {
        }
        $currency = (string)($codes[(int)($f['currency'] ?? 0)] ?? '');
        $show = (string)($f['currencycode'] ?? '0') === '1';
        $out = ['currency' => $currency, 'currency_show' => $show, 'decimals' => (int)($f['numberofdecimalpoint'] ?? 2),
            'decimal_point' => '.', 'thousands' => ',', 'date' => (string)($f['dateformat'] ?? 'Y/m/d'), 'tax' => 'excl'];
        $notes[] = ['imported', sprintf('price format %d decimals, "." point, "," thousands, currency %s%s; date %s', $out['decimals'], $currency ?: '-', $show ? ' shown' : ' hidden', $out['date'])];
        $notes[] = ['correct', 'Magebees writes the catalog price as stored, without tax; kept (tax: excl). Prices for a channel in the EU usually must include VAT: set tax to "incl" in Format when the channel says so'];
        if (!$show) {
            $notes[] = ['adapted', 'Magebees writes prices without the currency code through the store currency formatter (symbol, locale separators); here the currency is not shown and "." / "," separators are used'];
        }
        if (!empty($f['timeformat']) && $f['timeformat'] !== 'H:i:s') {
            $notes[] = ['none', 'time format "' . $f['timeformat'] . '" has no equivalent (dates only)'];
        }
        return [$out, $notes];
    }

    /**
     * Magebees stores days (0 = Sunday) and times as minutes of the day in UTC; the feed here reads them in the time zone
     * of its store view, so every day/time pair is converted and the pairs are written back as days x times.
     *
     * @return array{0: array{days: int[], times: string[]}, 1: array<int, array{0: string, 1: string}>}
     */
    private function schedule(string $serialized, int $storeId): array
    {
        $s = json_decode($serialized, true);
        $notes = [];
        if (!is_array($s) || empty($s['days']) || empty($s['times'])) {
            return [['days' => [], 'times' => []], $notes];
        }
        $tz = new \DateTimeZone((string)($this->scopeConfig->getValue('general/locale/timezone', 'store', $storeId) ?: 'UTC'));
        // each Magebees day (0 = Sunday) is placed on its next date counting from today (UTC), so the offset used is the one in force then
        $today = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $weekday = (int)$today->format('w');
        $pairs = [];
        $days = [];
        $times = [];
        foreach ((array)$s['days'] as $day) {
            foreach ((array)$s['times'] as $minutes) {
                $minutes = (int)$minutes;
                if ($minutes < 0 || $minutes >= 1440 || (int)$day < 0 || (int)$day > 6) {
                    $notes[] = ['adapted', "schedule entry day $day, $minutes minutes is outside a week; left out"];
                    continue;
                }
                $local = $today->modify('+' . (((int)$day - $weekday + 7) % 7) . ' days +' . $minutes . ' minutes')->setTimezone($tz);
                $time = $local->format('H:i');
                $d = (int)$local->format('w');
                $pairs[$d . ' ' . $time] = true;
                $days[$d] = true;
                $times[$time] = true;
            }
        }
        $days = array_keys($days);
        $times = array_keys($times);
        sort($days);
        sort($times);
        $notes[] = ['adapted', sprintf('schedule times are UTC minutes in Magebees; converted to %s with today\'s offset (%s; the times here follow the local clock, so they stay put when summer time changes): days %s at %s',
            $tz->getName(), $today->setTimezone($tz)->format('T'), implode(',', $days), implode(',', $times))];
        if (count($pairs) !== count($days) * count($times)) {
            $notes[] = ['adapted', 'after the conversion to the store time zone the day/time pairs are not every day x every time; the schedule runs the full grid of days x times'];
        }
        return [['days' => $days, 'times' => $times], $notes];
    }

    /** @return array{0: array, 1: array<int, array{0: string, 1: string}>} */
    private function delivery(string $serialized): array
    {
        $f = (array)json_decode($serialized, true);
        $notes = [];
        $enabled = (string)($f['enable_ftp_upload'] ?? '0') === '1';
        $protocol = in_array($f['protocol'] ?? '', ['ftp', 'sftp'], true) ? (string)$f['protocol'] : 'ftp';
        $host = (string)($f['host'] ?? '');
        $port = null;
        if (preg_match('/^(.*):(\d+)$/', $host, $m)) {
            [$host, $port] = [$m[1], (int)$m[2]];
        }
        $plain = (string)($f['password'] ?? '');
        // never active after an import: a copy on stage must not upload to the production server
        $d = ['type' => 'none', 'host' => $host, 'user' => (string)($f['username'] ?? ''),
            'password' => $plain === '' ? '' : $this->encryptor->encrypt($plain), 'path' => (string)($f['directory_path'] ?? ''),
            'passive' => empty($f['use_active_mode'])];
        $port !== null && $d['port'] = $port;
        if ($host !== '') {
            $d['saved_type'] = $protocol;
        }
        $enabled && $notes[] = ['correct', 'FTP delivery imported disabled — enable it after checking host/credentials'];
        if ($plain !== '') {
            $notes[] = ['correct', 'the FTP password is stored in plain text in the Magebees table; it is encrypted here. Change it on the server if the Magebees table has been seen by others'];
        }
        return [$d, $notes];
    }

    private function save(array $built, ?Feed $existing): Feed
    {
        $feed = $existing ?? $this->feedFactory->create();
        $settings = $built['settings'];
        if ($existing) {
            // runtime state of the feed in this module survives an update
            foreach (['state', 'analytics'] as $keep) {
                if ($existing->getSettings($keep)) {
                    $settings[$keep] = $existing->getSettings($keep);
                }
            }
            if (($hostKey = $existing->getSettings('delivery')['host_key'] ?? '') !== '') {
                $settings['delivery']['host_key'] = $hostKey;
            }
            if (($settings['delivery']['password'] ?? '') === '' && ($existing->getSettings('delivery')['password'] ?? '') !== '') {
                $settings['delivery']['password'] = $existing->getSettings('delivery')['password'];
            }
            $settings['general'] = ['compress' => 'none'] + $existing->getSettings('general');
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
}
