<?php
/**
 * SMCstylus_ProductFeed – Settings reader.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

class Config
{
    private const PREFIX = 'smc_product_feed/';

    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    public function getBatchSize(): int
    {
        return $this->positive('general/batch_size', 500);
    }

    public function getDefaultBudgetSeconds(): int
    {
        return $this->positive('general/budget_seconds', 600);
    }

    public function isServeInactiveStores(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'general/serve_inactive_stores');
    }

    public function getStaleDays(): int
    {
        return $this->positive('safety/stale_days', 2);
    }

    public function getUsedWindowDays(): int
    {
        return $this->positive('safety/used_window_days', 7);
    }

    public function getUnusedDays(): int
    {
        return $this->positive('safety/unused_days', 30);
    }

    public function getDropPercent(): int
    {
        return $this->positive('safety/drop_percent', 20);
    }

    public function getMissingPercent(): int
    {
        return $this->positive('safety/missing_percent', 10);
    }

    public function getDownloadRetentionDays(): int
    {
        return $this->positive('retention/download_days', 90);
    }

    public function getRunRetentionDays(): int
    {
        return $this->positive('retention/run_days', 90);
    }

    public function isAlertsEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'alerts/enabled');
    }

    /**
     * Alert recipients; none means no alert is sent.
     *
     * @return string[]
     */
    public function getRecipients(): array
    {
        $items = array_map('trim', explode(',', (string)$this->scopeConfig->getValue(self::PREFIX . 'alerts/recipients')));
        return array_values(array_unique(array_filter($items, static fn($item) => $item !== '')));
    }

    public function getSender(): string
    {
        return (string)$this->scopeConfig->getValue(self::PREFIX . 'alerts/sender') ?: 'general';
    }

    public function getEmailTemplate(): string
    {
        return (string)$this->scopeConfig->getValue(self::PREFIX . 'alerts/email_template')
            ?: 'smc_product_feed_alerts_email_template';
    }

    private function positive(string $path, int $default): int
    {
        $value = (int)$this->scopeConfig->getValue(self::PREFIX . $path);
        return $value > 0 ? $value : $default;
    }
}
