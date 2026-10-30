<?php
/**
 * SMCstylus_ProductFeed – Feeds list row actions.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Ui\Component\Listing\Column;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;

/** Row actions; each one is offered only to admins whose role allows it. Changes go out as POST (form key added by the grid). */
class Actions extends Column
{
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly UrlInterface $urlBuilder,
        private readonly AuthorizationInterface $authorization,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    public function prepareDataSource(array $dataSource)
    {
        foreach ($dataSource['data']['items'] ?? [] as $k => $row) {
            $id = (int)$row['feed_id'];
            $url = fn(string $action) => $this->urlBuilder->getUrl('smcproductfeed/feed/' . $action, ['id' => $id]);
            $auto = $row['mode'] === 'auto';
            $a = [];
            if ($this->allowed('edit')) {
                $a['edit'] = ['href' => $url('edit'), 'label' => __('Edit')];
            }
            if ($this->allowed('generate')) {
                // a confirm is what makes the grid send these as POST instead of a plain link
                $a['generate'] = ['href' => $url('generate'), 'label' => __('Generate'), 'post' => true,
                    'confirm' => ['title' => __('Generate feed'), 'message' => __('Generate this feed now? It is queued and runs within a minute.')]];
            }
            // the link carries the secret token: only who can edit sees it
            if ($row['url'] !== '' && $this->allowed('edit')) {
                $a['download'] = ['href' => $row['url'], 'label' => __('Download'), 'target' => '_blank'];
            }
            if ($this->allowed('edit')) {
                $a['mode'] = ['href' => $url('toggleMode'), 'post' => true,
                    'label' => $auto ? __('Switch to Manual') : __('Switch to Automatic'),
                    'confirm' => ['title' => $auto ? __('Switch to Manual') : __('Switch to Automatic'),
                        'message' => $auto ? __('Switch to Manual? It will generate only when you ask.')
                            : __('Switch to Automatic? It will generate on its schedule.')]];
                $a['duplicate'] = ['href' => $url('duplicate'), 'label' => __('Duplicate'), 'post' => true,
                    'confirm' => ['title' => __('Duplicate feed'), 'message' => __('Create a copy of this feed? The copy is Manual and disabled.')]];
            }
            if ($this->allowed('manage')) {
                $a['delete'] = ['href' => $url('delete'), 'label' => __('Delete'), 'post' => true,
                    'confirm' => ['title' => __('Delete feed'),
                        'message' => __('Delete this feed and its published file? The channel will stop receiving it.')]];
            }
            $dataSource['data']['items'][$k][$this->getName()] = $a;
        }
        return $dataSource;
    }

    private function allowed(string $what): bool
    {
        return $this->authorization->isAllowed('SMCstylus_ProductFeed::' . $what);
    }
}
