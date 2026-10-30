<?php
/**
 * SMCstylus_ProductFeed – Calculated fields list.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Block\Adminhtml\Calculated;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use SMCstylus\ProductFeed\Model\Calculated\Repository;
use SMCstylus\ProductFeed\Model\FeedRepository;

class Index extends Template
{
    public function __construct(
        Context $context,
        private readonly Repository $fields,
        private readonly FeedRepository $feeds,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /** @return array<string, array> */
    public function fields(): array
    {
        return $this->fields->all();
    }

    /** @return array<string, int> code => number of feeds that use it */
    public function usage(): array
    {
        $out = [];
        foreach ($this->feeds->listAll() as $feed) {
            $seen = [];
            $walk = function (array $defs) use (&$walk, &$seen): void {
                foreach ($defs as $d) {
                    $d->source['kind'] === 'calculated' && $seen[$d->source['code']] = true;
                    $walk($d->children);
                }
            };
            $walk($feed->getFields());
            foreach (array_keys($seen) as $code) {
                $out[$code] = ($out[$code] ?? 0) + 1;
            }
        }
        return $out;
    }

    public function canEdit(): bool
    {
        return $this->_authorization->isAllowed('SMCstylus_ProductFeed::edit');
    }

    public function url(string $action, array $params = []): string
    {
        return $this->getUrl('smcproductfeed/calculated/' . $action, $params);
    }
}
