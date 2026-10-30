<?php
/**
 * SMCstylus_ProductFeed – Categories Mapping block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Block\Adminhtml\Category;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\ProductFeed\Model\CategoryMap;
use SMCstylus\ProductFeed\Model\FeedRepository;
use SMCstylus\ProductFeed\Model\Taxonomy\Index as Taxonomy;

class Index extends Template
{
    public function __construct(
        Context $context,
        private readonly StoreManagerInterface $storeManager,
        private readonly FeedRepository $feeds,
        private readonly CategoryMap $map,
        private readonly Taxonomy $taxonomy,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /** @return array<int, string> store id => label */
    public function stores(): array
    {
        $out = [];
        foreach ($this->storeManager->getStores() as $s) {
            $out[(int)$s->getId()] = $s->getWebsite()->getName() . ' / ' . $s->getName();
        }
        return $out;
    }

    public function storeId(): int
    {
        $stores = $this->stores();
        $id = (int)$this->getRequest()->getParam('store');
        return isset($stores[$id]) ? $id : (int)array_key_first($stores);
    }

    /** @return array<int, string> id => name, the feeds of the chosen store */
    public function feedOptions(): array
    {
        $out = [];
        foreach ($this->feeds->listAll() as $f) {
            $f->getStoreId() === $this->storeId() && $out[(int)$f->getId()] = $f->getName();
        }
        return $out;
    }

    /** 0 = all feeds */
    public function feedId(): int
    {
        $id = (int)$this->getRequest()->getParam('feed');
        return isset($this->feedOptions()[$id]) ? $id : 0;
    }

    /** @return string[] */
    public function locales(): array
    {
        return $this->taxonomy->locales();
    }

    /** The asked language if downloaded, else the store's own, else en-US. */
    public function locale(): string
    {
        $have = $this->locales();
        $asked = (string)$this->getRequest()->getParam('locale');
        $own = str_replace('_', '-', (string)$this->_scopeConfig->getValue('general/locale/code', 'store', $this->storeId()));
        foreach ([$asked, $own, 'en-US'] as $l) {
            if (in_array($l, $have, true)) {
                return $l;
            }
        }
        return (string)($have[0] ?? '');
    }

    /** @return array<int, array{name: string, level: int, path: string, id: string, skip: bool, inherited: string}> */
    public function rows(): array
    {
        $own = $this->map->forFeed($this->feedId() ?: null);
        $global = $this->feedId() ? $this->map->forFeed(null) : [];
        $out = [];
        foreach ($this->map->categories($this->storeId()) as $cid => $c) {
            $r = $own[$cid] ?? null;
            $g = $global[$cid] ?? null;
            $out[$cid] = [
                'name' => $c['name'], 'level' => $c['level'],
                'path' => (string)($r['target_path'] ?? ''), 'id' => (string)($r['target_id'] ?? ''), 'skip' => !empty($r['skip']),
                'inherited' => $r === null && $g ? ((int)$g['skip'] ? (string)__('skipped') : (string)$g['target_path']) : '',
            ];
        }
        return $out;
    }

    public function canEdit(): bool
    {
        return $this->_authorization->isAllowed('SMCstylus_ProductFeed::edit');
    }

    public function url(string $action): string
    {
        return $this->getUrl('smcproductfeed/category/' . $action);
    }
}
