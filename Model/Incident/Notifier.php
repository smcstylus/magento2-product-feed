<?php
/**
 * SMCstylus_ProductFeed – Alert emails.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Incident;

use Magento\Backend\Model\UrlInterface as BackendUrl;
use Magento\Framework\App\Area;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Framework\Translate\Inline\StateInterface;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductFeed\Model\Config;
use SMCstylus\ProductFeed\Model\Feed;
use SMCstylus\ProductFeed\Model\FeedRepository;
use SMCstylus\ProductFeed\Model\RunResult;

/** Alerts are sent only when enabled and at least one valid recipient is set; there is no default recipient. */
class Notifier
{
    private const MAX_LINES = 50;
    private const DIGEST_TEMPLATE = 'smc_product_feed_digest_email_template';
    private const SUCCESS_TEMPLATE = 'smc_product_feed_success_email_template';

    public function __construct(
        private readonly Config $config,
        private readonly TransportBuilder $transportBuilder,
        private readonly StateInterface $inlineTranslation,
        private readonly BackendUrl $backendUrl,
        private readonly CacheInterface $cache,
        private readonly LoggerManager $loggerManager,
        private readonly Repository $incidents,
        private readonly FeedRepository $feeds
    ) {
    }

    public function canSend(): bool
    {
        return $this->config->isAlertsEnabled() && $this->validRecipients() !== [];
    }

    /**
     * One mail for the newly opened incidents and one for the recoveries, so a storm is one message.
     *
     * @param int[]|null $feedIds restrict to these feeds
     */
    public function flush(?array $feedIds = null): void
    {
        if (!$this->canSend()) {
            return;
        }
        $opened = [];
        $resolved = [];
        try {
            foreach ($this->incidents->unnotified($feedIds) as $incident) {
                if (!$this->incidents->markNotified((int)$incident['incident_id'])) {
                    continue;
                }
                $incident['resolved_at'] !== null ? $resolved[] = $incident : $opened[] = $incident;
            }
            $this->deliver($opened, false);
            $opened = [];
            $this->deliver($resolved, true);
            $resolved = [];
        } finally {
            // still listed = claimed but not delivered (a throw before or during a send)
            foreach (array_merge($opened, $resolved) as $incident) {
                $this->incidents->releaseNotified((int)$incident['incident_id']);
            }
        }
    }

    /** Only for a publish of a feed that asks for it (settings.general.notify_success). */
    public function sendSuccess(Feed $feed, RunResult $result): bool
    {
        if ($result->status !== 'published' || empty($feed->getSettings('general')['notify_success']) || !$this->canSend()) {
            return false;
        }
        return $this->send(self::SUCCESS_TEMPLATE, [
            'subject' => (string)__('[Product Feed] %1 published', $feed->getName()),
            'headline' => (string)__('%1 was published with %2 products.', $feed->getName(), $result->products),
            'details' => mb_substr($result->message, 0, 500),
            'feeds_url' => $this->feedsUrl(),
        ]);
    }

    /** @param array<int, array<string, mixed>> $claimed */
    private function deliver(array $claimed, bool $resolved): void
    {
        if (!$claimed) {
            return;
        }
        $sent = false;
        try {
            $sent = count($claimed) === 1 ? $this->sendOne($claimed[0], $resolved) : $this->sendBatch($claimed, $resolved);
        } finally {
            if (!$sent) {
                foreach ($claimed as $incident) {
                    $this->incidents->releaseNotified((int)$incident['incident_id']);
                }
            }
        }
    }

    /** @param array<string, mixed> $i */
    private function sendOne(array $i, bool $resolved): bool
    {
        $what = $this->feedName((int)$i['feed_id']);
        $label = $this->label($i);
        return $this->send($this->config->getEmailTemplate(), [
            'subject' => (string)($resolved ? __('Recovered: %1 (%2)', $label, $what) : __('Feed alert: %1 (%2)', $label, $what)),
            'headline' => $resolved ? (string)__('%1 is back to normal.', $what) : $label . ': ' . $what,
            'summary' => $this->summary($i, $what),
            'status_label' => (string)($resolved ? __('Resolved') : __('Open')),
            'opened_at' => (string)$i['opened_at'],
            'resolved_at' => $resolved ? (string)$i['resolved_at'] : '',
            'details' => mb_substr((string)$i['details'], 0, 500),
            'feeds_url' => $this->feedsUrl(),
        ]);
    }

    /** @param array<int, array<string, mixed>> $incidents */
    private function sendBatch(array $incidents, bool $resolved): bool
    {
        $count = count($incidents);
        $lines = [];
        foreach (array_slice($incidents, 0, self::MAX_LINES) as $i) {
            $line = sprintf('%s: %s (%s UTC)', $this->label($i), $this->feedName((int)$i['feed_id']), $i['opened_at']);
            $details = trim(mb_substr((string)$i['details'], 0, 120));
            $lines[] = $details === '' ? $line : $line . ' - ' . $details;
        }
        if ($count > self::MAX_LINES) {
            $lines[] = (string)__('and %1 more', $count - self::MAX_LINES);
        }
        $site = rtrim((string)preg_replace('#^https?://#', '', $this->backendUrl->getBaseUrl()), '/');
        return $this->send(self::DIGEST_TEMPLATE, [
            'subject' => (string)($resolved
                ? __('[Product Feed] %1 recovered on %2', $count, $site)
                : __('[Product Feed] %1 problems on %2', $count, $site)),
            'headline' => (string)($resolved ? __('%1 problems are back to normal.', $count) : __('%1 new problems.', $count)),
            'lines' => implode("\n", $lines),
            'feeds_url' => $this->feedsUrl(),
        ]);
    }

    private function send(string $template, array $vars): bool
    {
        $to = $this->validRecipients();
        if (!$to) {
            return false;
        }
        $this->inlineTranslation->suspend();
        try {
            $this->transport($template, $vars, $to);
            return true;
        } catch (\Throwable $e) {
            $this->loggerManager->getForModule('SMCstylus_ProductFeed')->error('Alert email not sent: ' . $e->getMessage());
            return false;
        } finally {
            $this->inlineTranslation->resume();
        }
    }

    /** @param string[] $to */
    protected function transport(string $template, array $vars, array $to): void
    {
        $builder = $this->transportBuilder
            ->setTemplateIdentifier($template)
            ->setTemplateOptions(['area' => Area::AREA_FRONTEND, 'store' => 0])
            ->setTemplateVars($vars)
            ->setFromByScope($this->config->getSender(), 0);
        foreach ($to as $address) {
            $builder->addTo($address);
        }
        $builder->getTransport()->sendMessage();
    }

    /** @return string[] */
    private function validRecipients(): array
    {
        $valid = [];
        $bad = [];
        foreach ($this->config->getRecipients() as $address) {
            filter_var($address, FILTER_VALIDATE_EMAIL) ? $valid[] = $address : $bad[] = $address;
        }
        if ($bad) {
            // once a day, not on every cron run
            $key = 'smc_product_feed_bad_recipients_' . md5(implode('|', $bad));
            if (!$this->cache->load($key)) {
                $this->cache->save('1', $key, [], 86400);
                $this->loggerManager->getForModule('SMCstylus_ProductFeed')->error('Invalid alert recipient(s) skipped: ' . implode(', ', $bad));
            }
        }
        return $valid;
    }

    private function feedName(int $feedId): string
    {
        try {
            return $this->feeds->get($feedId)->getName();
        } catch (\Throwable $e) {
            return '#' . $feedId;
        }
    }

    private function feedsUrl(): string
    {
        try {
            return $this->backendUrl->getUrl('smcproductfeed/feed/index');
        } catch (\Throwable $e) {
            return $this->backendUrl->getUrl('smcproductfeed/feed/index', ['_nosecret' => true]);
        }
    }

    /** @param array<string, mixed> $i */
    private function label(array $i): string
    {
        $labels = [
            'feed_failed' => __('Generation failed'),
            'feed_blocked' => __('Publishing refused'),
            'feed_stale' => __('Feed is out of date'),
            'feed_upload_failed' => __('Upload failed'),
        ];
        return (string)($labels[$i['type']] ?? $i['type']);
    }

    /** @param array<string, mixed> $i */
    private function summary(array $i, string $what): string
    {
        $texts = [
            'feed_failed' => __('The last run of %1 failed; the published file is still the old one.', $what),
            'feed_blocked' => __('The new file of %1 failed the safety checks and was not published.', $what),
            'feed_stale' => __('%1 is read by others but has not been generated for days. Time to generate it.', $what),
            'feed_upload_failed' => __('%1 was published, but sending it to the FTP/SFTP target failed.', $what),
        ];
        return (string)($texts[$i['type']] ?? $what);
    }
}
