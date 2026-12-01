<?php

namespace App\Support;

/**
 * Integer money helpers (pos-domain invariant 1). Products of two amounts can pass PHP_INT_MAX
 * on big sales, so the arithmetic is done in bcmath strings and only the result is an int.
 */
final class Money
{
    // round(a × b / c), half away from zero, a and b non-negative
    public static function mulDiv(int|string $a, int|string $b, int|string $c): int
    {
        if ((string) $c === '0') {
            return 0;
        }
        $num = bcmul((string) $a, (string) $b, 0);

        return (int) bcdiv(bcadd(bcmul($num, '2', 0), (string) $c, 0), bcmul((string) $c, '2', 0), 0);
    }

    // price (centavos) × quantity (decimal string, ≤ 3 places), rounded to a centavo
    public static function lineGross(int $price, string $quantity): int
    {
        return self::mulDiv($price, self::thousandths($quantity), 1000);
    }

    // "1.25" → 1250 (quantities have at most 3 decimals)
    public static function thousandths(string $quantity): int
    {
        return (int) bcmul($quantity, '1000', 0);
    }

    /**
     * Split $total over $weights in proportion, largest remainder first (ties: earliest), so the
     * parts add up exactly and none is above its exact share rounded up. Same algorithm as the
     * register's `allocate()` in src/utils/saleMath.js.
     *
     * @param  array<int|string, int>  $weights
     * @return array<int|string, int>
     */
    public static function allocate(int $total, array $weights): array
    {
        $sum = array_sum($weights);
        $parts = array_fill_keys(array_keys($weights), 0);
        if ($total === 0 || $sum === 0) {
            return $parts;
        }
        $remainders = [];
        $given = 0;
        foreach ($weights as $key => $w) {
            $num = bcmul((string) $total, (string) $w, 0);
            $parts[$key] = (int) bcdiv($num, (string) $sum, 0);
            $remainders[$key] = (int) bcmod($num, (string) $sum);
            $given += $parts[$key];
        }
        $left = $total - $given;
        if ($left > 0) {
            $order = array_keys($weights);
            $index = array_flip($order);
            usort($order, fn ($a, $b) => [$remainders[$b], $index[$a]] <=> [$remainders[$a], $index[$b]]);
            foreach (array_slice($order, 0, $left) as $key) {
                $parts[$key]++;
            }
        }

        return $parts;
    }
}
