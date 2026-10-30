<?php
/**
 * SMCstylus_ProductFeed – Feeds list cells.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Ui\Component\Listing\Column;

use Magento\Framework\Escaper;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;

/** HTML cells of the feeds list; the column name picks the cell. Everything from the data is escaped here. */
class Cell extends Column
{
    private const CHANNEL_COLORS = ['google' => 'g', 'facebook' => 'm', 'amazon' => 'a', 'rtb' => 'r'];
    private const PILLS = ['ok' => 'ok', 'stale' => 'err', 'error' => 'err', 'unused' => 'grey', 'never' => 'grey'];

    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly Escaper $escaper,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    public function prepareDataSource(array $dataSource)
    {
        $name = $this->getName();
        foreach ($dataSource['data']['items'] ?? [] as $k => $row) {
            $dataSource['data']['items'][$k][$name] = match ($name) {
                'name' => $this->feed($row),
                'channel' => $this->channel($row),
                'state' => $this->state($row),
                'published_at' => $this->generated($row),
                'read_by' => $this->readBy($row),
                'mode' => $this->mode($row),
                'used' => $this->e((string)($row['used'] ? __('Yes') : __('No'))),
                default => $this->e((string)($row[$name] ?? '')),
            };
        }
        return $dataSource;
    }

    private function feed(array $r): string
    {
        $sub = $this->e($r['store']) . ' · ' . $this->e(strtoupper($r['format']));
        if (!$r['is_active']) {
            $sub .= ' · ' . $this->e((string)__('Disabled'));
        }
        return '<div class="smcpf-name">' . $this->e($r['name']) . '</div><div class="smcpf-sub">' . $sub . '</div>';
    }

    private function channel(array $r): string
    {
        $c = $r['channel'];
        $cls = self::CHANNEL_COLORS[$c] ?? 'c';
        return '<span class="smcpf-chan"><span class="smcpf-logo smcpf-' . $cls . '" aria-hidden="true">'
            . $this->e(mb_strtoupper(mb_substr($c, 0, 1))) . '</span>' . $this->e(ucfirst($c)) . '</span>';
    }

    private function state(array $r): string
    {
        $label = match ($r['state']) {
            'ok' => __('Up to date'),
            'stale' => __('Behind: %1 days', (int)$r['days_behind']),
            'error' => __('Error'),
            'unused' => __('Not read'),
            default => __('Never generated'),
        };
        return '<span class="smcpf-pill smcpf-' . self::PILLS[$r['state']] . '">' . $this->e((string)$label) . '</span>';
    }

    private function generated(array $r): string
    {
        if ($r['published_at'] === '') {
            return '<span class="smcpf-sub">-</span>';
        }
        return $this->e($r['published_at']) . '<div class="smcpf-sub">'
            . $this->e((string)__('%1 in file, %2 left out', $r['published_count'], $r['skipped_count'])) . '</div>';
    }

    private function readBy(array $r): string
    {
        if ($r['read_by'] === '') {
            return '<span class="smcpf-sub">' . $this->e((string)__('Nobody yet')) . '</span>';
        }
        $tip = (string)__('Recent readers: %1', implode(', ', $r['read_recent']));
        return '<span title="' . $this->escaper->escapeHtmlAttr($tip) . '">' . $this->e(ucfirst($r['read_by'])) . '</span>';
    }

    private function mode(array $r): string
    {
        $auto = $r['mode'] === 'auto';
        return '<span class="smcpf-switch"><b' . ($auto ? '' : ' class="on"') . '>' . $this->e((string)__('Manual')) . '</b><b'
            . ($auto ? ' class="on"' : '') . '>' . $this->e((string)__('Automatic')) . '</b></span>';
    }

    private function e(string $s): string
    {
        return $this->escaper->escapeHtml($s);
    }
}
