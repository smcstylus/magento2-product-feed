<?php
/**
 * SMCstylus_ProductFeed – Feed profile.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model;

use Magento\Framework\Model\AbstractModel;
use SMCstylus\ProductFeed\Api\Data\FeedInterface;
use SMCstylus\ProductFeed\Model\Field\Definition;
use SMCstylus\ProductFeed\Model\ResourceModel\Feed as FeedResource;

class Feed extends AbstractModel implements FeedInterface
{
    protected function _construct(): void
    {
        $this->_init(FeedResource::class);
    }

    public function getName(): string
    {
        return (string)$this->getData('name');
    }

    public function getFilename(): string
    {
        return (string)$this->getData('filename');
    }

    public function getToken(): string
    {
        return (string)$this->getData('token');
    }

    public function getIsActive(): bool
    {
        return (bool)$this->getData('is_active');
    }

    public function getStoreId(): int
    {
        return (int)$this->getData('store_id');
    }

    public function getChannel(): string
    {
        return (string)($this->getData('channel') ?? 'custom');
    }

    public function getFormat(): string
    {
        return (string)($this->getData('format') ?? 'csv');
    }

    public function getMode(): string
    {
        return (string)($this->getData('mode') ?? 'manual');
    }

    public function getSchedule(): array
    {
        return (array)$this->getData('schedule');
    }

    public function getSafety(): array
    {
        return (array)$this->getData('safety');
    }

    public function getStatus(): string
    {
        return (string)($this->getData('status') ?? 'new');
    }

    public function getPublishedCount(): int
    {
        return (int)$this->getData('published_count');
    }

    public function getSkippedCount(): int
    {
        return (int)$this->getData('skipped_count');
    }

    public function getLastSlotAt(): ?string
    {
        return $this->getData('last_slot_at') ?: null;
    }

    public function getPublishedAt(): ?string
    {
        return $this->getData('published_at') ?: null;
    }

    public function getSettings(string $section): array
    {
        return (array)(((array)$this->getData('settings'))[$section] ?? []);
    }

    /** Replaces one settings section. */
    public function setSettings(string $section, array $values): self
    {
        $all = (array)$this->getData('settings');
        $all[$section] = $values;
        return $this->setData('settings', $all);
    }

    public function getFields(): array
    {
        return array_map(
            static fn(array $f) => Definition::fromArray($f),
            array_values(array_filter((array)($this->getSettings('content')['fields'] ?? []), 'is_array'))
        );
    }

    /** @param array[] $fields raw field arrays, as stored */
    public function setFields(array $fields): self
    {
        return $this->setSettings('content', ['fields' => array_values($fields)] + $this->getSettings('content'));
    }
}
