<?php
/**
 * SMCstylus_ProductFeed – Generator.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\MainCore\Model\Job\BoundedRun;
use SMCstylus\ProductFeed\Model\Delivery\Uploader;
use SMCstylus\ProductFeed\Model\Product\BatchProvider;
use SMCstylus\ProductFeed\Model\Product\StoreScope;
use SMCstylus\ProductFeed\Model\ResourceModel\Feed as FeedResource;
use SMCstylus\ProductFeed\Model\Safety\Checker;
use SMCstylus\ProductFeed\Model\Safety\ChannelRules;
use SMCstylus\ProductFeed\Model\Writer\RowBuilder;
use SMCstylus\ProductFeed\Model\Writer\WriterProvider;

/**
 * One feed, one run: stream to a temp file, check it, and only then replace the public file.
 * A failed, killed or over-budget run never touches public/.
 */
class Generator
{
    private const TMP_KEEP_SECONDS = 7 * 86400;

    public function __construct(
        private readonly FeedRepository $feeds,
        private readonly FeedResource $feedResource,
        private readonly BatchProvider $batches,
        private readonly RowBuilder $rowBuilder,
        private readonly WriterProvider $writers,
        private readonly StoreScope $scope,
        private readonly ChannelRules $rules,
        private readonly Checker $checker,
        private readonly Publisher $publisher,
        private readonly Uploader $uploader,
        private readonly RunRepository $runs,
        private readonly BoundedRun $boundedRun,
        private readonly Config $config,
        private readonly DirectoryList $directories,
        private readonly LoggerManager $loggerManager
    ) {
    }

    public function generate(int $feedId, bool $force = false): RunResult
    {
        $feed = $this->feeds->get($feedId);
        $runId = $this->runs->start($feedId);
        $feed->setData('run_id', (string)$runId);
        try {
            $result = $this->run($feed, $runId, $force);
        } catch (\Throwable $e) {
            // an exception can quote the temp path, which contains the token
            $msg = $feed->getToken() === '' ? $e->getMessage() : str_replace($feed->getToken(), '[token]', $e->getMessage());
            $this->loggerManager->getForModule('SMCstylus_ProductFeed')->error('Feed ' . $feedId . ' run ' . $runId . ' failed: ' . $msg);
            $result = new RunResult('failed', 0, 0, [], $msg);
        }
        // no message may carry the token (it is part of the temp file name)
        if ($feed->getToken() !== '' && (str_contains($result->message, $feed->getToken()) || str_contains((string)$result->uploadError, $feed->getToken()))) {
            $result = new RunResult($result->status, $result->products, $result->skipped, $result->reasons,
                str_replace($feed->getToken(), '[token]', $result->message),
                $result->uploadError === null ? null : str_replace($feed->getToken(), '[token]', $result->uploadError));
        }
        // close the run row first: whatever happens to the feed save, a run never stays "running"
        $this->runs->finish($runId, $result, $result->status === 'published');
        if (in_array($result->status, ['failed', 'blocked'], true)) {
            try {
                $this->feedResource->patchRun($feedId, ['status' => 'error']);
            } catch (\Throwable $e) {
                $this->loggerManager->getForModule('SMCstylus_ProductFeed')->error('Feed ' . $feedId . ' status not saved: ' . $e->getMessage());
            }
        }
        return $result;
    }

    private function run(Feed $feed, int $runId, bool $force): RunResult
    {
        $root = $this->directories->getPath(DirectoryList::VAR_DIR) . '/smcstylus/product-feed';
        if (!is_dir($root . '/tmp') && !mkdir($root . '/tmp', 0775, true) && !is_dir($root . '/tmp')) {
            throw new \RuntimeException('Cannot create ' . $root . '/tmp');
        }
        $this->cleanTmp($root . '/tmp');
        $tmp = sprintf('%s/tmp/%d-%s-%d', $root, $feed->getId(), $feed->getToken(), $runId);

        if (!$feed->getFields()) {
            return new RunResult('failed', 0, 0, [], (string)__('The feed has no fields; add them in the Content tab.'));
        }
        $writer = $this->writers->create($feed);
        $closed = false;
        $skipped = 0;
        $reasons = [];
        $error = null;
        $channel = $feed->getChannel();
        $format = $feed->getFormat();
        $batches = $this->batches->batches($feed);
        $started = false;
        try {
            $summary = $this->boundedRun->execute(
                'smcstylus_product_feed_' . $feed->getId(),
                (int)($feed->getSettings('general')['budget_seconds'] ?? 0) ?: $this->config->getDefaultBudgetSeconds(),
                function () use ($batches, $writer, $tmp, $feed, $root, &$started): array {
                    if ($started) {
                        $batches->next();
                    } else {
                        // the temp file exists only once this run holds the lock
                        $writer->open($tmp, $feed);
                        $this->cleanFeedTmp($root . '/tmp', (int)$feed->getId(), $tmp);
                    }
                    $started = true;
                    // one item = one whole batch, so the store emulation wraps the batch
                    return $batches->valid() ? [$batches->current()] : [];
                },
                function (array $rows) use ($feed, $writer, $channel, $format, &$skipped, &$reasons): void {
                    // one emulation per batch; every value lookup inside reuses it
                    $this->scope->run($feed->getStoreId(), function () use ($rows, $feed, $writer, $channel, $format, &$skipped, &$reasons): void {
                        foreach ($rows as $row) {
                            $built = $this->rowBuilder->build($row, $feed);
                            $errors = $this->rules->rowErrors($channel, $built);
                            if ($errors) {
                                $skipped++;
                                $reasons[$errors[0]] = ($reasons[$errors[0]] ?? 0) + 1;
                                continue;
                            }
                            $writer->write($this->rules->withIdentifierRule($channel, $format, $built));
                        }
                    });
                },
                static function () use (&$error): bool {
                    return $error === null;
                },
                static function ($batch, \Throwable $e) use (&$error): void {
                    $error ??= $e;
                },
                'smcstylus_product_feed:' . $feed->getId()
            );
            if ($summary->stoppedBy === 'lock') {
                return new RunResult('skipped', 0, 0, [], 'Another run of this feed is in progress; nothing done.');
            }
            if ($error !== null) {
                return new RunResult('failed', $writer->count(), $skipped, $reasons, $error->getMessage());
            }
            // the budget can run out right after the last batch: that run is complete, not over budget
            if ($summary->stoppedBy === 'budget' && !($started && $summary->claimed === $summary->processed && $this->drained($batches))) {
                return new RunResult('failed', $writer->count(), $skipped, $reasons,
                    'Time budget exceeded; the public file was left untouched. Temp file kept (run ' . $runId . ').');
            }
            $writer->close();
            $closed = true;
            $count = $writer->count();
            $found = $this->checker->split($feed, $count, $skipped, $feed->getPublishedCount() ?: null, $tmp);
            // --force overrides the thresholds only; an empty or broken file never goes public
            if ($found['hard'] || ($found['soft'] && !$force)) {
                return new RunResult('blocked', $count, $skipped, $reasons,
                    implode(' ', array_merge($found['hard'], $found['soft'])) . ' Not published; temp file kept (run ' . $runId . ').');
            }
            return $this->publish($feed, $tmp, $count, $skipped, $reasons, $found['soft'] ? 'Published anyway (forced): ' . implode(' ', $found['soft']) : '');
        } finally {
            if (!$closed) {
                $writer->abort();
            }
        }
    }

    private function publish(Feed $feed, string $tmp, int $count, int $skipped, array $reasons, string $note): RunResult
    {
        $general = $feed->getSettings('general');
        $mode = (string)($general['compress'] ?? 'none');
        $previous = $feed->getSettings('state')['file'] ?? null;
        // a name another feed still serves is not ours to delete
        if ($previous !== null && $this->feeds->servedByOther((string)$previous, (int)$feed->getId())) {
            $previous = null;
        }
        $served = $this->publisher->publish(
            $tmp,
            dirname($tmp, 2) . '/public',
            $feed->getFilename(),
            in_array($mode, Compressor::MODES, true) ? $mode : 'none',
            $previous
        );
        // only the columns this run owns; the feed row loaded at the start may be stale by now
        $this->feedResource->patchRun((int)$feed->getId(), [
            'status' => 'ok', 'published_at' => gmdate('Y-m-d H:i:s'), 'published_count' => $count, 'skipped_count' => $skipped,
        ], ['state' => ['file' => $feed->getFilename(), 'compress' => in_array($mode, Compressor::MODES, true) ? $mode : 'none']]);

        $message = trim($note);
        $uploadError = null;
        if ($this->uploader->isEnabled($feed)) {
            $keyBefore = $feed->getSettings('delivery')['host_key'] ?? '';
            try {
                $message = trim($message . ' ' . $this->uploader->upload($feed, $served));
            } catch (\Throwable $e) {
                // the feed is published; the target is not, which the run message and log say
                $this->loggerManager->getForModule('SMCstylus_ProductFeed')->error('Upload of feed ' . $feed->getId() . ' failed: ' . $e->getMessage());
                $message = trim($message . ' Upload failed: ' . $e->getMessage());
                $uploadError = $e->getMessage();
            }
            if (($feed->getSettings('delivery')['host_key'] ?? '') !== $keyBefore) {
                $this->feedResource->patchRun((int)$feed->getId(), [], ['delivery' => ['host_key' => $feed->getSettings('delivery')['host_key']]]);
            }
        }
        return new RunResult('published', $count, $skipped, $reasons, $message, $uploadError);
    }

    private function drained(\Iterator $batches): bool
    {
        $batches->next();
        return !$batches->valid();
    }

    /** Older temp files of this feed go once this run holds the lock; the newest one stays for diagnosis. */
    private function cleanFeedTmp(string $dir, int $feedId, string $current): void
    {
        $old = array_filter(glob($dir . '/' . $feedId . '-*') ?: [], static fn($f) => is_file($f) && $f !== $current);
        usort($old, static fn($a, $b) => filemtime($b) <=> filemtime($a) ?: strcmp($b, $a));
        foreach (array_slice($old, 1) as $file) {
            @unlink($file);
        }
    }

    private function cleanTmp(string $dir): void
    {
        foreach (glob($dir . '/*') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < time() - self::TMP_KEEP_SECONDS) {
                @unlink($file);
            }
        }
    }
}
