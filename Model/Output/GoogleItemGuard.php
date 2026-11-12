<?php
/**
 * SMCstylus_ProductFeed – Google item sanity guard.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Output;

/**
 * Keeps the Google sale tags of one item honest, whatever the source data says: a sale price that is not lower
 * than the price, a sale period that already ended and a period without a sale price are all dropped, and the
 * availability gets Google's spelling. Works on the top-level entries of a built row; other channels are untouched.
 */
class GoogleItemGuard
{
    private const AVAILABILITY = [
        'instock' => 'in_stock', 'outofstock' => 'out_of_stock', 'preorder' => 'preorder', 'backorder' => 'backorder',
    ];

    /**
     * @param array $row as built by RowBuilder
     * @param bool $googleChannel true: bare names (price) count too; false: only g: tags
     * @param bool $blank true (CSV keeps its columns): dropped values are emptied; false: the entries are removed
     * @param int|null $now generation time, a unix timestamp
     */
    public function apply(array $row, bool $googleChannel, bool $blank, ?int $now = null): array
    {
        $at = [];
        foreach ($row as $i => $e) {
            if (in_array($e['def']->type, ['field', 'static'], true) && is_string($e['value'])) {
                $tag = strtolower((string)preg_split('/\s+/', trim($e['def']->tag))[0]);
                if (str_starts_with($tag, 'g:') || $googleChannel) {
                    $at[preg_replace('/^g:/', '', $tag)] ??= $i;
                }
            }
        }
        if (!$at) {
            return $row;
        }
        $val = static fn(string $n): string => isset($at[$n]) ? trim($row[$at[$n]]['value']) : '';
        if (isset($at['availability'])) {
            $key = preg_replace('/[\s_-]+/', '', strtolower($val('availability')));
            if (isset(self::AVAILABILITY[$key])) {
                $row[$at['availability']]['value'] = self::AVAILABILITY[$key];
            }
        }
        $dropSale = false;
        if ($val('sale_price_effective_date') !== '') {
            $end = $this->periodEnd($val('sale_price_effective_date'));
            $dropSale = $val('sale_price') === '' || ($end !== null && $end < ($now ?? time()));
        }
        if (!$dropSale && $val('sale_price') !== '' && $val('price') !== '') {
            $p = $this->amount($val('price'));
            $s = $this->amount($val('sale_price'));
            $dropSale = $p && $s && $p[1] === $s[1] && $s[0] >= $p[0];
        }
        $drop = [];
        if ($dropSale) {
            $drop = array_filter([$at['sale_price'] ?? null, $at['sale_price_effective_date'] ?? null], static fn($i) => $i !== null);
        }
        foreach ($drop as $i) {
            if ($blank) {
                $row[$i]['value'] = '';
            } else {
                unset($row[$i]);
            }
        }
        return $blank ? $row : array_values($row);
    }

    /** @return array{0: float, 1: string}|null amount and upper-case currency ('' when none) */
    private function amount(string $v): ?array
    {
        if (!preg_match('/^(\d[\d.,]*)\s*([A-Za-z]{3})?$/', $v, $m)) {
            return null;
        }
        $n = $m[1];
        // both separators: the last one is the decimal point; only a comma: it is the decimal point
        $dec = max((int)strrpos($n, ','), (int)strrpos($n, '.'));
        $n = $dec && strrpos($n, ',') !== false && strrpos($n, '.') !== false
            ? str_replace([',', '.'], '', substr($n, 0, $dec)) . '.' . substr($n, $dec + 1)
            : str_replace(',', '.', $n);
        return is_numeric($n) ? [(float)$n, strtoupper($m[2] ?? '')] : null;
    }

    /** End of a "start/end" ISO period with its own offset; null when it cannot be read. */
    private function periodEnd(string $v): ?int
    {
        $parts = explode('/', $v);
        try {
            return count($parts) === 2 ? (new \DateTimeImmutable(trim($parts[1])))->getTimestamp() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
