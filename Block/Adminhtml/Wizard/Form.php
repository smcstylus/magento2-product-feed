<?php
/**
 * SMCstylus_ProductFeed – Wizard form block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Block\Adminhtml\Wizard;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory as AttributeCollectionFactory;
use Magento\Directory\Model\ResourceModel\Country\CollectionFactory as CountryCollectionFactory;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\ProductFeed\Model\Channel\Registry;

class Form extends Template
{
    public function __construct(
        Context $context,
        private readonly \Magento\Backend\Model\Session $session,
        private readonly Registry $registry,
        private readonly StoreManagerInterface $storeManager,
        private readonly AttributeCollectionFactory $attributes,
        private readonly CategoryCollectionFactory $categories,
        private readonly CountryCollectionFactory $countries,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /** What a refused Save left in the session (read once): the posted values and the error. */
    public function restored(): array
    {
        return $this->restored ??= (array)($this->session->getSmcpfWizard(true) ?: []);
    }

    private ?array $restored = null;

    public function channels(): array
    {
        return $this->registry->all();
    }

    public function saveUrl(): string
    {
        return $this->getUrl('smcproductfeed/wizard/save');
    }

    public function previewUrl(): string
    {
        return $this->getUrl('smcproductfeed/wizard/preview');
    }

    public function listUrl(): string
    {
        return $this->getUrl('smcproductfeed/feed/index');
    }

    /** @return array<int, array{id: int, label: string, country: string, currency: string}> */
    public function stores(): array
    {
        $out = [];
        foreach ($this->storeManager->getStores() as $store) {
            $out[] = [
                'id' => (int)$store->getId(),
                'label' => $store->getWebsite()->getName() . ' / ' . $store->getName(),
                'country' => (string)$this->_scopeConfig->getValue('general/country/default', 'store', $store->getId()),
                'currency' => (string)$store->getDefaultCurrencyCode(),
            ];
        }
        return $out;
    }

    /** @return array<string, string> code => label (code), product attributes with a label */
    public function attributeOptions(): array
    {
        $out = [];
        $collection = $this->attributes->create()->addVisibleFilter()->setOrder('frontend_label', 'ASC');
        foreach ($collection as $attribute) {
            if ((string)$attribute->getFrontendLabel() !== '') {
                $out[$attribute->getAttributeCode()] = $attribute->getFrontendLabel() . ' (' . $attribute->getAttributeCode() . ')';
            }
        }
        return $out;
    }

    /** @return array<string, string> code => name */
    public function countryOptions(): array
    {
        return array_column($this->countries->create()->loadData()->toOptionArray(false), 'label', 'value');
    }

    /** @return array<int, string> category id => name indented by depth, in tree order */
    public function categoryOptions(): array
    {
        $collection = $this->categories->create()->addAttributeToSelect('name')->addFieldToFilter('level', ['gt' => 1]);
        $items = $collection->getItems();
        uasort($items, static fn($a, $b) => array_map('intval', explode('/', (string)$a->getPath())) <=> array_map('intval', explode('/', (string)$b->getPath())));
        $out = [];
        foreach ($items as $c) {
            $out[(int)$c->getId()] = str_repeat("\u{00A0}\u{00A0}", max(0, (int)$c->getLevel() - 2)) . $c->getName();
        }
        return $out;
    }

    /** The default of an attribute input: the first of the template's candidates that exists. */
    public function defaultAttribute(array $input, array $options): string
    {
        foreach ((array)($input['default'] ?? []) as $code) {
            if (isset($options[$code])) {
                return $code;
            }
        }
        return '';
    }
}
