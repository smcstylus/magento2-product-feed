<?php
/**
 * SMCstylus_ProductFeed – Feed repository.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model;

use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\ProductFeed\Model\ResourceModel\Feed as FeedResource;
use SMCstylus\ProductFeed\Model\ResourceModel\Feed\CollectionFactory;

class FeedRepository
{
    private FeedFactory $feedFactory;
    private FeedResource $resource;
    private CollectionFactory $collectionFactory;
    private StoreManagerInterface $storeManager;

    public function __construct(
        FeedFactory $feedFactory,
        FeedResource $resource,
        CollectionFactory $collectionFactory,
        StoreManagerInterface $storeManager
    ) {
        $this->storeManager = $storeManager;
        $this->feedFactory = $feedFactory;
        $this->resource = $resource;
        $this->collectionFactory = $collectionFactory;
    }

    public function get(int $id): Feed
    {
        $feed = $this->feedFactory->create();
        $this->resource->load($feed, $id);
        if (!$feed->getId()) {
            throw new NoSuchEntityException(__('Feed %1 does not exist.', $id));
        }
        return $feed;
    }

    public function getByToken(string $token): ?Feed
    {
        $feed = $this->collectionFactory->create()->addFieldToFilter('token', $token)->setPageSize(1)->getFirstItem();
        return $feed->getId() ? $this->get((int)$feed->getId()) : null;
    }

    /**
     * Name of the file the download serves: the one last published (not the edited file name), with the
     * extension of the compression it was published with. Null until the first publish.
     */
    public function servedName(Feed $feed): ?string
    {
        $state = $feed->getSettings('state');
        $file = (string)($state['file'] ?? '');
        return $file === '' ? null : $file . Compressor::extension((string)($state['compress'] ?? $feed->getSettings('general')['compress'] ?? 'none'));
    }

    public function publicUrl(Feed $feed): string
    {
        $store = $feed->getStoreId() > 0 ? $this->storeManager->getStore($feed->getStoreId()) : $this->storeManager->getDefaultStoreView();
        return $store->getBaseUrl(UrlInterface::URL_TYPE_WEB) . 'smcfeed/get/' . $feed->getToken() . '/'
            . rawurlencode($this->servedName($feed) ?? $feed->getFilename());
    }

    public function save(Feed $feed): Feed
    {
        Publisher::assertFilename($feed->getFilename());
        if ($feed->getToken() === '') {
            $feed->setData('token', self::newToken());
        }
        // switching to automatic starts from now: no catch-up run for slots that passed while it was manual
        if ($feed->getId() && $feed->getOrigData('mode') !== null && $feed->getOrigData('mode') !== 'auto' && $feed->getMode() === 'auto') {
            $feed->setData('last_slot_at', gmdate('Y-m-d H:i:s'));
        }
        foreach ($this->listAll() as $other) {
            if ((int)$other->getId() !== (int)$feed->getId() && strcasecmp($other->getFilename(), $feed->getFilename()) === 0) {
                throw new LocalizedException(__('File name already used by feed %1', $other->getName()));
            }
        }
        try {
            $this->resource->save($feed);
        } catch (AlreadyExistsException $e) {
            // two saves with the same file name at once: the unique index decides, the message is the same
            foreach ($this->listAll() as $other) {
                if ((int)$other->getId() !== (int)$feed->getId() && strcasecmp($other->getFilename(), $feed->getFilename()) === 0) {
                    throw new LocalizedException(__('File name already used by feed %1', $other->getName()));
                }
            }
            throw $e;
        }
        return $this->get((int)$feed->getId());
    }

    public function delete(int $id): void
    {
        $this->resource->delete($this->get($id));
    }

    public function duplicate(int $id): Feed
    {
        $copy = $this->feedFactory->create();
        $copy->setData(array_diff_key($this->get($id)->getData(), array_flip([
            'feed_id', 'token', 'last_slot_at', 'published_at', 'published_count', 'skipped_count',
            'status', 'created_at', 'updated_at',
        ])));
        // the copy has served nothing yet: no served file name
        $settings = $copy->getData('settings');
        if (is_array($settings)) {
            unset($settings['state']);
            $copy->setData('settings', $settings);
        }
        $copy->setData('name', mb_substr($copy->getName(), 0, 255 - 7) . ' (copy)')
            ->setData('filename', $this->copyFilename($copy->getFilename()))
            ->setData('mode', 'manual')
            ->setData('is_active', 0)
            ->setData('token', self::newToken());
        return $this->save($copy);
    }

    /** True when another feed serves a file of this name (settings.state.file). */
    public function servedByOther(string $file, int $exceptId): bool
    {
        foreach ($this->listAll() as $other) {
            if ((int)$other->getId() !== $exceptId && ($other->getSettings('state')['file'] ?? null) === $file) {
                return true;
            }
        }
        return false;
    }

    public function regenerateToken(int $id): string
    {
        $feed = $this->get($id);
        $feed->setData('token', self::newToken());
        $this->resource->save($feed);
        return $feed->getToken();
    }

    /** @return Feed[] */
    public function listAll(): array
    {
        return array_values($this->collectionFactory->create()->setOrder('feed_id', 'ASC')->getItems());
    }

    private function copyFilename(string $name): string
    {
        $used = array_map(static fn(Feed $f) => strtolower($f->getFilename()), $this->listAll());
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $base = $ext === '' ? $name : substr($name, 0, -strlen($ext) - 1);
        $suffix = $ext === '' ? '' : '.' . $ext;
        $try = $base . '-copy' . $suffix;
        for ($n = 2; in_array(strtolower($try), $used, true); $n++) {
            $try = $base . '-copy-' . $n . $suffix;
        }
        return $try;
    }

    private static function newToken(): string
    {
        return bin2hex(random_bytes(16));
    }
}
