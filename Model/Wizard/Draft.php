<?php
/**
 * SMCstylus_ProductFeed – Wizard draft.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Wizard;

use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\ProductFeed\Model\Channel\Registry;
use SMCstylus\ProductFeed\Model\Feed;
use SMCstylus\ProductFeed\Model\FeedFactory;
use SMCstylus\ProductFeed\Model\FeedRepository;
use SMCstylus\ProductFeed\Model\Publisher;

/** The wizard's form turned into an unsaved feed; every value is checked here, whatever the browser sent. */
class Draft
{
    public function __construct(
        private readonly Registry $channels,
        private readonly FeedFactory $feedFactory,
        private readonly FeedRepository $feeds,
        private readonly StoreManagerInterface $storeManager,
        private readonly EavConfig $eav
    ) {
    }

    /** @param bool $named false when name and file name are not needed (nothing is saved) */
    public function feed(array $in, bool $named = true): Feed
    {
        $code = (string)($in['channel'] ?? '');
        if (!$this->channels->has($code)) {
            throw new InvalidInput(__('Choose a channel.'), 'channel');
        }
        $channel = $this->channels->all()[$code];
        $storeId = (int)($in['store_id'] ?? 0);
        try {
            $store = $storeId > 0 ? $this->storeManager->getStore($storeId) : null;
        } catch (NoSuchEntityException $e) {
            $store = null;
        }
        if (!$store) {
            throw new InvalidInput(__('Choose a store view.'), 'store_id');
        }
        $name = trim((string)($in['name'] ?? ''));
        $filename = trim((string)($in['filename'] ?? ''));
        if ($named) {
            if ($name === '' || mb_strlen($name) > 255) {
                throw new InvalidInput(__('Enter a feed name (up to 255 characters).'), 'name');
            }
            try {
                Publisher::assertFilename($filename);
            } catch (LocalizedException $e) {
                throw new InvalidInput(__($e->getMessage()), 'filename');
            }
            foreach ($this->feeds->listAll() as $other) {
                if (strcasecmp($other->getFilename(), $filename) === 0) {
                    throw new InvalidInput(__('File name already used by feed %1', $other->getName()), 'filename');
                }
            }
        }
        $inputs = $this->inputs($channel, (array)($in['input'] ?? []));
        $flag = static fn(string $k) => !empty($in['quick'][$k]) && $in['quick'][$k] !== '0';
        $quick = [
            'visible' => $flag('visible'), 'in_stock' => $flag('in_stock'),
            'enabled' => $flag('enabled'), 'exclude_disabled_parent' => $flag('exclude_disabled_parent'),
            'exclude_categories' => array_values(array_unique(array_map(
                'intval',
                array_filter((array)($in['exclude_categories'] ?? []), static fn($id) => is_scalar($id) && ctype_digit((string)$id) && (int)$id > 0)
            ))),
        ];
        $feed = $this->feedFactory->create();
        $feed->setData([
            'name' => $name, 'filename' => $filename, 'store_id' => $storeId, 'channel' => $code,
            'format' => $channel['format'], 'mode' => 'manual', 'is_active' => 1,
        ]);
        return $feed->setSettings('general', ['compress' => 'none'])
            ->setSettings('conditions', ['quick' => $quick])
            ->setSettings('content', (array)($channel['content'] ?? []))
            ->setFields($this->channels->fields($code, $inputs, (string)$store->getDefaultCurrencyCode()));
    }

    /** @return array<string, string> */
    private function inputs(array $channel, array $raw): array
    {
        $out = [];
        foreach ($channel['inputs'] as $def) {
            $v = is_scalar($raw[$def['code']] ?? null) ? trim((string)$raw[$def['code']]) : '';
            $label = $def['label'];
            if ($v === '' && !empty($def['required'])) {
                throw new InvalidInput(__('%1 is required.', $label), 'input[' . $def['code'] . ']');
            }
            $valid = match ($def['type']) {
                'taxonomy' => $v === '' || (bool)preg_match('/^\d{1,9}$/', $v),
                'country' => (bool)preg_match('/^[A-Za-z]{2}$/', $v),
                'price' => $v === '' || (is_numeric($v) && (float)$v >= 0 && (float)$v < 1000000),
                'attribute' => $v === '' || (bool)preg_match('/^[a-z0-9_]{1,60}$/', $v) && (int)$this->eav->getAttribute('catalog_product', $v)->getId() > 0,
                default => true,
            };
            if (!$valid) {
                throw new InvalidInput(__('%1 is not valid.', $label), 'input[' . $def['code'] . ']');
            }
            $out[$def['code']] = $def['type'] === 'country' ? strtoupper($v) : $v;
        }
        return $out;
    }
}
