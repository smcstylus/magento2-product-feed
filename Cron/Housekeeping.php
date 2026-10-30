<?php
/**
 * SMCstylus_ProductFeed – Housekeeping.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Cron;

use Magento\Framework\App\Filesystem\DirectoryList;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductFeed\Model\Config;
use SMCstylus\ProductFeed\Model\Download\Logger;
use SMCstylus\ProductFeed\Model\Incident\Repository as Incidents;
use SMCstylus\ProductFeed\Model\RunRepository;

/** Daily: old download log, run history, resolved incidents and leftover temp files. */
class Housekeeping
{
    private const INCIDENT_DAYS = 90;
    private const TMP_DAYS = 7;

    public function __construct(
        private readonly Config $config,
        private readonly Logger $downloads,
        private readonly RunRepository $runs,
        private readonly Incidents $incidents,
        private readonly DirectoryList $directories,
        private readonly LoggerManager $loggerManager
    ) {
    }

    /** Never throws: each step fails on its own and is logged. */
    public function execute(): void
    {
        $steps = [
            fn() => $this->downloads->purgeOlderThan($this->config->getDownloadRetentionDays()),
            fn() => $this->runs->purgeOlderThan($this->config->getRunRetentionDays()),
            fn() => $this->incidents->purgeResolvedOlderThan(self::INCIDENT_DAYS),
            fn() => $this->cleanTmp(),
        ];
        foreach ($steps as $step) {
            try {
                $step();
            } catch (\Throwable $e) {
                $this->loggerManager->getForModule('SMCstylus_ProductFeed')->error('Housekeeping step failed: ' . $e->getMessage());
            }
        }
    }

    private function cleanTmp(): void
    {
        $dir = $this->directories->getPath(DirectoryList::VAR_DIR) . '/smcstylus/product-feed/tmp';
        foreach (glob($dir . '/*') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < time() - self::TMP_DAYS * 86400) {
                @unlink($file);
            }
        }
    }
}
