<?php
/**
 * SMCstylus_ProductFeed – Wizard preview.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Wizard;

use SMCstylus\ProductFeed\Model\Channel\Registry;
use SMCstylus\ProductFeed\Model\Product\BatchProvider;
use SMCstylus\ProductFeed\Model\Product\StoreScope;
use SMCstylus\ProductFeed\Model\Safety\ChannelRules;
use SMCstylus\ProductFeed\Model\Writer\RowBuilder;

/** The first products of a draft feed, as the channel will get them; nothing is saved or written. */
class Previewer
{
    public const ROWS = 10;

    public function __construct(
        private readonly Draft $draft,
        private readonly Registry $channels,
        private readonly BatchProvider $batches,
        private readonly RowBuilder $rowBuilder,
        private readonly ChannelRules $rules,
        private readonly StoreScope $scope
    ) {
    }

    /** @return array{columns: string[], rows: array<int, array{cells: string[], errors: string[]}>, problems: int} */
    public function preview(array $input): array
    {
        $feed = $this->draft->feed($input);
        $channel = $feed->getChannel();
        $columns = $this->channels->all()[$channel]['preview'];
        $rows = [];
        foreach ($this->batches->batches($feed, null, self::ROWS) as $batch) {
            $this->scope->run($feed->getStoreId(), function () use ($batch, $feed, $channel, $columns, &$rows): void {
                foreach ($batch as $row) {
                    $built = $this->rowBuilder->build($row, $feed);
                    $values = $this->values($built);
                    $rows[] = [
                        'cells' => array_map(static fn(string $c) => $values[strtolower($c)] ?? '', $columns),
                        'errors' => $this->rules->rowErrors($channel, $built),
                    ];
                }
            });
        }
        return [
            'columns' => $columns,
            'rows' => $rows,
            'problems' => count(array_filter($rows, static fn(array $r) => $r['errors'] !== [])),
        ];
    }

    /** @return array<string, string> lower case tag => value, groups flattened, a top-level tag beats the same tag inside a group, the last of equal top-level tags wins */
    private function values(array $built): array
    {
        $values = [];
        foreach ($built as $e) {
            if ($e['def']->type === 'group') {
                $values = $this->values($e['value']) + $values;
            } elseif ($e['def']->type !== 'raw') {
                $values[strtolower($e['def']->tag)] = is_array($e['value']) ? implode(', ', $e['value']) : (string)$e['value'];
            }
        }
        return $values;
    }
}
