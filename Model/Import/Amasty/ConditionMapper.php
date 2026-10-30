<?php
/**
 * SMCstylus_ProductFeed – Amasty condition mapper.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Import\Amasty;

use SMCstylus\ProductFeed\Model\Rule\Condition\Combine;
use SMCstylus\ProductFeed\Model\Rule\Condition\Inventory;
use SMCstylus\ProductFeed\Model\Rule\Condition\Product;

/** Amasty's stored rule tree (conditions_serialized) to ours: same attribute, operator and value, our classes. */
class ConditionMapper
{
    /** @var string[] conditions that could not be mapped */
    private array $problems = [];

    /** @return string[] */
    public function problems(): array
    {
        return $this->problems;
    }

    /**
     * @return array{tree: ?array, count: int} tree is null when the profile has no condition at all
     */
    public function map(string $serialized): array
    {
        $this->problems = [];
        $data = json_decode($serialized, true);
        if (!is_array($data) || empty($data['conditions'])) {
            return ['tree' => null, 'count' => 0];
        }
        $count = 0;
        $tree = $this->node($data, $count);
        return ['tree' => $tree, 'count' => $count];
    }

    private function node(array $n, int &$count): array
    {
        $type = (string)($n['type'] ?? '');
        if (str_ends_with($type, '\\Combine')) {
            $kids = [];
            foreach ((array)($n['conditions'] ?? []) as $child) {
                if (is_array($child) && ($mapped = $this->node($child, $count)) !== []) {
                    $kids[] = $mapped;
                }
            }
            return ['type' => Combine::class, 'aggregator' => ($n['aggregator'] ?? 'all') === 'any' ? 'any' : 'all',
                'value' => (string)($n['value'] ?? '1'), 'conditions' => $kids];
        }
        $class = match (true) {
            str_ends_with($type, '\\Product\\Inventory') => Inventory::class,
            str_ends_with($type, '\\Product') => Product::class,
            default => null,
        };
        if ($class === null) {
            $this->problems[] = "condition type '$type' (attribute " . json_encode($n['attribute'] ?? null) . ')';
            return [];
        }
        $count++;
        return ['type' => $class, 'attribute' => $n['attribute'] ?? null, 'operator' => $n['operator'] ?? '==', 'value' => $n['value'] ?? ''];
    }
}
