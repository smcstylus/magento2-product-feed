<?php
/**
 * SMCstylus_ProductFeed – About page block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Block\Adminhtml\About;

use SMCstylus\MainCore\Block\Adminhtml\AbstractAbout;

class Index extends AbstractAbout
{
    /**
     * @inheritdoc
     */
    public function getModuleSystemName(): string
    {
        return 'SMCstylus_ProductFeed';
    }

    /**
     * @inheritdoc
     */
    public function getIconClass(): string
    {
        return 'ri-rss-line';
    }

    /**
     * @inheritdoc
     */
    public function getHelpUrl(): ?string
    {
        return $this->getUrl('smcproductfeed/help/index');
    }

    /**
     * @inheritdoc
     */
    public function getConfigUrl(): ?string
    {
        return $this->getUrl('adminhtml/system_config/edit', ['section' => 'smc_product_feed']);
    }

    /**
     * @inheritdoc
     */
    public function getCapabilityGroups(): array
    {
        return [
            [
                'label' => (string)__('What it does'),
                'items' => [
                    ['icon' => 'ri-rss-line', 'title' => (string)__('Product feeds for every channel'), 'text' => (string)__('Builds the product files for Google, Facebook and other channels on a schedule, from the catalog of the store.')],
                    ['icon' => 'ri-shield-check-line', 'title' => (string)__('Never publishes a broken file'), 'text' => (string)__('A new file replaces the published one only when it passes the safety checks, so a bad run never reaches the channel.')],
                    ['icon' => 'ri-mail-send-line', 'title' => (string)__('Tells you when a feed has a problem'), 'text' => (string)__('One email when a feed is late or blocked, and one when it is fine again.')],
                ],
            ],
        ];
    }
}
