<?php
/**
 * SMCstylus_ProductFeed – Feed profile contract.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Api\Data;

use SMCstylus\ProductFeed\Model\Field\Definition;

interface FeedInterface
{
    public const SECTIONS = ['general', 'content', 'format', 'conditions', 'schedule', 'analytics', 'delivery', 'safety'];

    public function getId();

    public function getName(): string;

    public function getFilename(): string;

    public function getToken(): string;

    public function getIsActive(): bool;

    public function getStoreId(): int;

    public function getChannel(): string;

    public function getFormat(): string;

    public function getMode(): string;

    public function getSchedule(): array;

    public function getSafety(): array;

    public function getStatus(): string;

    public function getPublishedCount(): int;

    public function getSkippedCount(): int;

    public function getLastSlotAt(): ?string;

    public function getPublishedAt(): ?string;

    /** @param string $section one of self::SECTIONS */
    public function getSettings(string $section): array;

    /** @return Definition[] */
    public function getFields(): array;
}
