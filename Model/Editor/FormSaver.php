<?php
/**
 * SMCstylus_ProductFeed – Editor save.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Editor;

use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\ProductFeed\Model\Channel\Registry;
use SMCstylus\ProductFeed\Model\Calculated\Repository;
use SMCstylus\ProductFeed\Model\Compressor;
use SMCstylus\ProductFeed\Model\Feed;
use SMCstylus\ProductFeed\Model\FeedRepository;
use SMCstylus\ProductFeed\Model\Field\Definition;
use SMCstylus\ProductFeed\Model\Field\Schema;
use SMCstylus\ProductFeed\Model\Publisher;
use SMCstylus\ProductFeed\Model\Rule\Condition\Combine;
use SMCstylus\ProductFeed\Model\Rule\Condition\Inventory;
use SMCstylus\ProductFeed\Model\Rule\Condition\Product;
use SMCstylus\ProductFeed\Model\Rule\RuleFactory;

/**
 * Turns the editor post into a saved feed. Everything is checked first; one refused value saves nothing.
 * The runtime state (settings.state, last_slot_at, published_*, token, run history), the encrypted password and
 * the pinned host key are never touched by a plain save.
 */
class FormSaver
{
    public const TABS = ['general', 'content', 'format', 'conditions', 'schedule', 'analytics', 'ftp', 'safety', 'activity'];
    private const FORMATS = ['csv', 'txt', 'xml'];
    private const DELIMITERS = [',', ';', '|', "\t"];
    private const ENCLOSURES = ['"', "'", ' ', 'none'];
    private const DELIVERY = ['none', 'ftp', 'ftps', 'sftp'];
    private const RULE_TYPES = [Combine::class, Product::class, Inventory::class];

    public function __construct(
        private readonly FeedRepository $feeds,
        private readonly Registry $channels,
        private readonly StoreManagerInterface $storeManager,
        private readonly EncryptorInterface $encryptor,
        private readonly RuleFactory $ruleFactory,
        private readonly TemplateText $text
    ) {
    }

    /**
     * @param array $post the whole POST: `feed` (all tabs) and `rule` (the rule widget posts rule[conditions][...])
     * @param bool $canManage the admin may change where the feed is uploaded to (::manage)
     * @throws InvalidForm
     */
    public function save(int $id, array $post, bool $canManage = false): Feed
    {
        $feed = $this->feeds->get($id);
        if ($errors = $this->apply($feed, $post, $canManage)) {
            throw new InvalidForm($errors);
        }
        try {
            return $this->feeds->save($feed);
        } catch (LocalizedException $e) {
            throw new InvalidForm(['filename' => $e->getMessage()]);
        }
    }

    /**
     * Puts the posted values on the feed object without saving it (the live preview uses the same path).
     *
     * @return array<string, string|string[]> the refused values, empty when all is well
     */
    public function apply(Feed $feed, array $post, bool $canManage = false): array
    {
        $in = (array)($post['feed'] ?? []);
        $errors = [];
        $this->general($feed, $in, $errors);
        $this->content($feed, $in, $errors);
        $this->format($feed, (array)($in['format'] ?? []), $errors);
        $this->conditions($feed, (array)($in['quick'] ?? []), self::postedTree($post), $errors);
        $this->schedule($feed, $in, $errors);
        $this->analytics($feed, (array)($in['utm'] ?? []), $errors);
        $this->delivery($feed, (array)($in['delivery'] ?? []), $canManage, $errors);
        $this->safety($feed, (array)($in['safety'] ?? []), $errors);
        return $errors;
    }

    private function general(Feed $feed, array $in, array &$errors): void
    {
        $name = trim((string)($in['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 255) {
            $errors['name'] = (string)__('Enter a feed name (up to 255 characters).');
        }
        $filename = trim((string)($in['filename'] ?? ''));
        try {
            Publisher::assertFilename($filename);
        } catch (LocalizedException $e) {
            $errors['filename'] = $e->getMessage();
        }
        $storeId = (int)($in['store_id'] ?? 0);
        try {
            $storeId > 0 && $this->storeManager->getStore($storeId);
            $storeId > 0 || throw new NoSuchEntityException(__('x'));
        } catch (NoSuchEntityException $e) {
            $errors['store_id'] = (string)__('Choose a store view.');
        }
        $format = (string)($in['file_format'] ?? '');
        in_array($format, self::FORMATS, true) || $errors['file_format'] = (string)__('Choose CSV, TXT or XML.');
        $channel = (string)($in['channel'] ?? 'custom');
        ($channel === 'custom' || $this->channels->has($channel)) || $errors['channel'] = (string)__('Unknown channel.');
        $compress = (string)($in['compress'] ?? 'none');
        in_array($compress, Compressor::MODES, true) || $errors['compress'] = (string)__('Unknown compression.');
        $budget = trim((string)($in['budget_seconds'] ?? ''));
        if ($budget !== '' && (!ctype_digit($budget) || (int)$budget < 10 || (int)$budget > 86400)) {
            $errors['budget_seconds'] = (string)__('Use a number of seconds between 10 and 86400, or leave empty for the default.');
        }
        $general = $feed->getSettings('general');
        $general['compress'] = $compress;
        $budget !== '' && ctype_digit($budget) ? $general['budget_seconds'] = (int)$budget : $general = array_diff_key($general, ['budget_seconds' => 1]);
        $general['notify_success'] = !empty($in['notify_success']) && $in['notify_success'] !== '0';
        $feed->setSettings('general', $general);
        $feed->addData(['name' => $name, 'filename' => $filename, 'store_id' => $storeId, 'format' => $format, 'channel' => $channel,
            'is_active' => !empty($in['is_active']) && $in['is_active'] !== '0' ? 1 : 0]);
    }

    private function content(Feed $feed, array $in, array &$errors): void
    {
        $content = $feed->getSettings('content');
        $raw = json_decode((string)($in['fields_json'] ?? ''), true);
        if (($in['fields_mode'] ?? '') === 'text') {
            // the text view is the truth when it was the one on screen; a bad line refuses the save and the text stays in the form
            [$defs, $problems] = $this->text->parse((string)($in['fields_text'] ?? ''), ($in['file_format'] ?? '') === 'xml' ? 'xml' : 'csv');
            if ($problems) {
                $errors['fields'] = $problems;
            } elseif (!$defs) {
                $errors['fields'] = [(string)__('Add at least one field.')];
            } else {
                $content['fields'] = array_map(static fn(Definition $d) => $d->toArray(), $defs);
            }
        } elseif (!is_array($raw) || !array_is_list($raw)) {
            $errors['fields'] = [(string)__('The field list could not be read. Reload the page and try again.')];
        } elseif (!$raw) {
            $errors['fields'] = [(string)__('Add at least one field.')];
        } else {
            $raw = array_values(array_filter($raw, 'is_array'));
            $problems = Schema::validate($raw);
            if ($problems) {
                $errors['fields'] = $problems;
            } else {
                $content['fields'] = array_map(static fn(array $f) => Definition::fromArray($f)->toArray(), $raw);
            }
        }
        $delimiter = (string)($in['delimiter'] ?? ',');
        $delimiter === '\t' && $delimiter = "\t";
        $enclosure = (string)($in['enclosure'] ?? '"');
        in_array($delimiter, self::DELIMITERS, true) || $errors['delimiter'] = (string)__('Choose comma, semicolon, pipe or tab.');
        in_array($enclosure, self::ENCLOSURES, true) || $errors['enclosure'] = (string)__('Choose a quote character or none.');
        $flag = static fn(string $k) => !empty($in[$k]) && $in[$k] !== '0';
        $content['delimiter'] = $delimiter;
        $content['enclosure'] = $enclosure;
        $content['excel_safe'] = $flag('excel_safe');
        $content['bom'] = $flag('bom');
        $itemTag = trim((string)($in['item_tag'] ?? ''));
        if ($itemTag !== '' && !preg_match('/^[A-Za-z_][A-Za-z0-9_.:-]{0,63}$/', $itemTag)) {
            $errors['item_tag'] = (string)__('Use an XML tag name such as item or entry.');
        }
        $content['item_tag'] = $itemTag;
        if (($in['file_format'] ?? '') === 'xml') {
            // for XML "header" is the text before the items; for CSV it is the column-name flag
            $content['header'] = (string)($in['xml_header'] ?? '');
            $content['footer'] = (string)($in['xml_footer'] ?? '');
            if (($content['header'] !== '' || $content['footer'] !== '') && !$this->wellFormed(($content['header'] ?: '<r>') . ($content['footer'] ?: '</r>'))) {
                $errors['xml_header'] = (string)__('Header and footer together must make well-formed XML.');
            }
        } else {
            $content['header'] = $flag('header');
        }
        $feed->setSettings('content', $content);
    }

    private function wellFormed(string $xml): bool
    {
        $prev = libxml_use_internal_errors(true);
        $ok = simplexml_load_string($xml) !== false;
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        return $ok;
    }

    private function format(Feed $feed, array $in, array &$errors): void
    {
        $v = $feed->getSettings('format');
        $currency = strtoupper(trim((string)($in['currency'] ?? '')));
        if ($currency !== '' && !preg_match('/^[A-Z]{3}$/', $currency)) {
            $errors['format.currency'] = (string)__('Use a 3-letter currency code, or leave empty for the store currency.');
        }
        $decimals = (string)($in['decimals'] ?? '2');
        if (!preg_match('/^[0-4]$/', $decimals)) {
            $errors['format.decimals'] = (string)__('Use 0 to 4 decimals.');
        }
        foreach (['decimal_point' => '.', 'thousands' => ','] as $k => $default) {
            $s = (string)($in[$k] ?? $default);
            if (mb_strlen($s) > 1) {
                $errors['format.' . $k] = (string)__('Use one character, or leave empty.');
            }
        }
        $date = trim((string)($in['date'] ?? 'Y-m-d'));
        if ($date === '' || strlen($date) > 40) {
            $errors['format.date'] = (string)__('Enter a PHP date format such as Y-m-d.');
        }
        $tax = (string)($in['tax'] ?? 'incl');
        in_array($tax, ['incl', 'excl'], true) || $errors['format.tax'] = (string)__('Choose with or without tax.');
        $feed->setSettings('format', [
            'currency' => $currency, 'currency_show' => !empty($in['currency_show']) && $in['currency_show'] !== '0',
            'decimals' => (int)$decimals, 'decimal_point' => (string)($in['decimal_point'] ?? '.'),
            'thousands' => (string)($in['thousands'] ?? ','), 'date' => $date, 'tax' => $tax,
        ] + $v);
    }

    /**
     * The rule tree the widget posted (flat: "1", "1--1"...) with plain class names, or null when the POST has none.
     * The widget names its fields rule[conditions][...] and sends the generated "\\Interceptor" subclass as the type.
     *
     * @return array<string, mixed>|null
     */
    public static function postedTree(array $post): ?array
    {
        $tree = $post['rule']['conditions'] ?? $post['conditions'] ?? null;
        if (!is_array($tree)) {
            return null;
        }
        foreach ($tree as $k => $node) {
            is_array($node) && isset($node['type']) && $tree[$k]['type'] = Repository::canonicalType((string)$node['type']);
        }
        return $tree;
    }

    /** A stored/asArray tree with plain class names (the loaded condition objects report their Interceptor class). */
    private static function plain(array $node): array
    {
        isset($node['type']) && $node['type'] = Repository::canonicalType((string)$node['type']);
        isset($node['conditions']) && $node['conditions'] = array_map(static fn($c) => self::plain((array)$c), (array)$node['conditions']);
        return $node;
    }

    /** @param array<string, mixed>|null $tree null = the POST carried no rule tree: the stored rules stay */
    private function conditions(Feed $feed, array $quick, ?array $tree, array &$errors): void
    {
        $flag = static fn(string $k) => !empty($quick[$k]) && $quick[$k] !== '0';
        $out = ['quick' => [
            'visible' => $flag('visible'), 'in_stock' => $flag('in_stock'), 'enabled' => $flag('enabled'),
            'exclude_disabled_parent' => $flag('exclude_disabled_parent'), 'skip_mapped_categories' => $flag('skip_mapped_categories'),
            'exclude_categories' => array_values(array_unique(array_map('intval', array_filter(
                (array)($quick['exclude_categories'] ?? []),
                static fn($c) => is_scalar($c) && ctype_digit((string)$c) && (int)$c > 0
            )))),
        ]];
        $stored = $feed->getSettings('conditions');
        if ($tree === null) {
            isset($stored['rules']) && $out['rules'] = $stored['rules'];
        } else {
            foreach ($tree as $node) {
                if (!is_array($node) || !in_array($node['type'] ?? '', self::RULE_TYPES, true)) {
                    $errors['conditions'] = (string)__('The rule contains a condition this module does not know.');
                    break;
                }
            }
            if (!isset($errors['conditions'])) {
                $rule = $this->ruleFactory->create();
                $rule->loadPost(['conditions' => $tree]);
                $array = self::plain($rule->getConditions()->asArray());
                // a tree with no conditions left is how the widget says "no rule": the stored rules go
                !empty($array['conditions']) && $out['rules'] = $array;
            }
        }
        $feed->setSettings('conditions', $out + array_diff_key($stored, ['quick' => 1, 'rules' => 1]));
    }

    private function schedule(Feed $feed, array $in, array &$errors): void
    {
        $mode = (string)($in['mode'] ?? 'manual') === 'auto' ? 'auto' : 'manual';
        $sched = (array)($in['schedule'] ?? []);
        $days = array_values(array_unique(array_map('intval', array_filter(
            (array)($sched['days'] ?? []),
            static fn($d) => is_scalar($d) && preg_match('/^[0-6]$/', (string)$d)
        ))));
        sort($days);
        $times = array_values(array_unique(array_filter(
            array_map(static fn($t) => is_scalar($t) ? trim((string)$t) : '', (array)($sched['times'] ?? [])),
            static fn(string $t) => (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t)
        )));
        sort($times);
        if ($mode === 'auto' && (!$days || !$times)) {
            $errors['schedule'] = (string)__('Automatic needs at least one day and one time.');
        }
        $feed->setData('mode', $mode);
        $feed->setData('schedule', $days || $times ? ['days' => $days, 'times' => $times] : $feed->getSchedule());
    }

    private function analytics(Feed $feed, array $in, array &$errors): void
    {
        $out = [];
        foreach (['source', 'medium', 'campaign', 'term', 'content'] as $k) {
            $v = trim((string)($in[$k] ?? ''));
            if (mb_strlen($v) > 100 || preg_match('/[\x00-\x1f]/', $v)) {
                $errors['utm.' . $k] = (string)__('Up to 100 characters, no line breaks.');
            }
            $v !== '' && $out[$k] = $v;
        }
        $feed->setSettings('analytics', $out);
    }

    /**
     * The Delivery values alone, the same checks as a save: used by Test connection.
     *
     * @return array<string, string> the refused values
     */
    public function applyDelivery(Feed $feed, array $in, bool $canManage): array
    {
        $errors = [];
        $this->delivery($feed, $in, $canManage, $errors);
        return $errors;
    }

    /**
     * Where a feed is uploaded to (type, host, port, user) is changed only by ::manage; a new target never inherits the
     * stored password (it would be sent to whoever the host now is) and starts without a pinned host key.
     */
    private function delivery(Feed $feed, array $in, bool $canManage, array &$errors): void
    {
        $old = $feed->getSettings('delivery');
        $type = (string)($in['type'] ?? 'none');
        in_array($type, self::DELIVERY, true) || $errors['delivery.type'] = (string)__('Choose none, FTP, FTPS or SFTP.');
        if ($type === 'none') {
            // switching the upload off sends nothing anywhere; the stored target and secrets stay as they were
            $feed->setSettings('delivery', ['type' => 'none'] + $old);
            return;
        }
        $host = trim((string)($in['host'] ?? ''));
        $port = trim((string)($in['port'] ?? ''));
        $path = trim((string)($in['path'] ?? ''));
        $user = trim((string)($in['user'] ?? ''));
        $ca = trim((string)($in['ca_path'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9]([A-Za-z0-9.:-]{0,251}[A-Za-z0-9])?$/', $host)) {
            $errors['delivery.host'] = (string)__('Enter the server name or IP address, without ftp:// or spaces.');
        }
        if ($port !== '' && (!ctype_digit($port) || (int)$port < 1 || (int)$port > 65535)) {
            $errors['delivery.port'] = (string)__('Use a port between 1 and 65535, or leave empty for the default.');
        }
        if (str_contains($path, '..') || preg_match('/[\x00-\x1f]/', $path)) {
            $errors['delivery.path'] = (string)__('The remote folder cannot contain "..".');
        }
        // the certificate file is part of where the password goes; ca_path is checked on disk only for ::manage,
        // so an ::edit user cannot probe which files exist
        $target = static fn(array $d) => [(string)($d['type'] ?? ''), strtolower(trim((string)($d['host'] ?? ''))),
            ctype_digit((string)($d['port'] ?? '')) ? (string)(int)$d['port'] : '', trim((string)($d['user'] ?? '')), trim((string)($d['ca_path'] ?? ''))];
        $new = ['type' => $type, 'host' => $host, 'port' => $port !== '' && ctype_digit($port) ? (int)$port : '', 'user' => $user, 'path' => $path,
            'passive' => !empty($in['passive']) && $in['passive'] !== '0', 'ca_path' => $ca];
        $password = (string)($in['password'] ?? '');
        if ($target($old) === $target($new)) {
            // blank password = keep the stored one; the pinned host key is never edited here
            $new['password'] = $password === '' ? (string)($old['password'] ?? '') : $this->encryptor->encrypt($password);
            isset($old['host_key']) && $new['host_key'] = $old['host_key'];
        } elseif (!$canManage) {
            $errors['delivery.target'] = (string)__('Changing the upload type, server, port, user or CA file needs the permission "Publish Anyway, Delete and Regenerate Token".');
        } elseif ($password === '') {
            $errors['delivery.password'] = (string)__('Enter the password for the new server.');
        } else {
            $new['password'] = $this->encryptor->encrypt($password);
            $new['host_key'] = '';
        }
        if ($ca !== '' && !isset($errors['delivery.target']) && $ca !== trim((string)($old['ca_path'] ?? ''))
            && ($ca[0] !== '/' || str_contains($ca, '..') || !is_file($ca) || !is_readable($ca))) {
            $errors['delivery.ca_path'] = (string)__('Enter the absolute path of a readable certificate file, without "..".');
        }
        $feed->setSettings('delivery', $new);
    }

    private function safety(Feed $feed, array $in, array &$errors): void
    {
        $out = $feed->getSafety();
        foreach (['drop_percent', 'missing_percent'] as $k) {
            $v = trim((string)($in[$k] ?? ''));
            unset($out[$k]);
            if ($v === '') {
                continue;
            }
            if (!ctype_digit($v) || (int)$v < 1 || (int)$v > 100) {
                $errors['safety.' . $k] = (string)__('Use a whole number from 1 to 100, or leave empty for the default.');
            } else {
                $out[$k] = (int)$v;
            }
        }
        $feed->setData('safety', $out);
    }
}
