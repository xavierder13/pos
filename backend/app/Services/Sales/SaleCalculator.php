<?php

namespace App\Services\Sales;

// The sale's money, computed in ONE place (pos-domain invariant 4). The register mirrors this exactly
// in frontend/src/pages/register/saleMath.js: change both together (the tests pin the same cases).
//
// All amounts are integer centavos; prices are VAT-inclusive (PH). Steps:
//  1. gross per line = round(unit_price × qty)                       (half up)
//  2a. SC/PWD (statutory): on eligible lines only. Vatable eligible lines lose their VAT first:
//      net = round(gross_sum × 10000 / (10000 + rate)), the difference is `vat_exempt`, and they count
//      as VAT-exempt sales. Then discount = round(base × statutory rate) where base = those nets +
//      the eligible exempt / zero-rated gross. No manual discount on the same sale.
//  2b. Manual: discount = round(subtotal × pct), spread over every line.
//  3. VAT = round(vatable_after_discount × rate / (10000 + rate)) over the lines still vatable.
// Each sale-level amount is rounded ONCE, then spread over its lines by the largest-remainder method
// (shares add up exactly, never negative, never above the line's weight).
final class SaleCalculator
{
    /** round(num / den), half up; num ≥ 0, den > 0 */
    public static function rdiv(int $num, int $den): int
    {
        return intdiv(2 * $num + $den, 2 * $den);
    }

    /** round(price × qty) for a quantity with up to 3 decimals */
    public static function gross(int $unitPrice, string $quantity): int
    {
        return self::rdiv($unitPrice * (int) bcmul($quantity, '1000', 0), 1000);
    }

    /**
     * Split $amount over $weights in proportion: floor each share, then hand the leftover centavos to
     * the largest remainders (ties: the earlier line).
     *
     * @param  array<int, int>  $weights
     * @return array<int, int> same keys
     */
    public static function allocate(int $amount, array $weights): array
    {
        $total = array_sum($weights);
        if ($total <= 0 || $amount === 0) {
            return array_map(fn () => 0, $weights);
        }
        $shares = [];
        $order = [];
        $pos = 0;
        foreach ($weights as $key => $w) {
            $product = $amount * $w;
            $shares[$key] = intdiv($product, $total);
            $order[] = ['key' => $key, 'rem' => $product % $total, 'pos' => $pos++];
        }
        $left = $amount - array_sum($shares);
        usort($order, fn ($a, $b) => [$b['rem'], $a['pos']] <=> [$a['rem'], $b['pos']]);
        foreach ($order as $o) {
            if ($left <= 0) {
                break;
            }
            $shares[$o['key']]++;
            $left--;
        }

        return $shares;
    }

    /**
     * @param  array<int, array{unit_price:int, quantity:string, tax_class:string, eligible:bool}>  $lines
     * @param  int  $discountPctHundredths  manual discount: 1250 = 12.5 %
     * @param  array{rate_bp:int, vat_exempt:bool}|null  $statutory  SC/PWD
     * @return array{lines: array<int, array<string, mixed>>, totals: array<string, int>}
     */
    public static function compute(array $lines, int $vatRateBp, int $discountPctHundredths = 0, ?array $statutory = null): array
    {
        $out = [];
        foreach ($lines as $i => $line) {
            $out[$i] = [
                'gross_amount' => self::gross($line['unit_price'], (string) $line['quantity']),
                'discount_amount' => 0,
                'vat_exempt_amount' => 0,
                'vat_amount' => 0,
                'invoice_class' => $line['tax_class'],
                'sc_pwd_applied' => false,
            ];
        }
        $subtotal = array_sum(array_column($out, 'gross_amount'));
        $manualDiscount = 0;
        $statutoryDiscount = 0;
        $vatExempt = 0;

        if ($statutory !== null) {
            $eligible = array_keys(array_filter($lines, fn ($l) => $l['eligible']));
            $vatableEligible = array_values(array_filter($eligible, fn ($i) => $lines[$i]['tax_class'] === 'vatable'));

            if ($statutory['vat_exempt'] && $vatableEligible) {
                $grossVatable = array_sum(array_map(fn ($i) => $out[$i]['gross_amount'], $vatableEligible));
                $vatExempt = $grossVatable - self::rdiv($grossVatable * 10000, 10000 + $vatRateBp);
                $weights = array_combine($vatableEligible, array_map(fn ($i) => $out[$i]['gross_amount'], $vatableEligible));
                foreach (self::allocate($vatExempt, $weights) as $i => $share) {
                    $out[$i]['vat_exempt_amount'] = $share;
                    $out[$i]['invoice_class'] = 'exempt';
                }
            }

            $weights = [];
            foreach ($eligible as $i) {
                $weights[$i] = $out[$i]['gross_amount'] - $out[$i]['vat_exempt_amount'];
                $out[$i]['sc_pwd_applied'] = true;
            }
            $statutoryDiscount = self::rdiv(array_sum($weights) * $statutory['rate_bp'], 10000);
            foreach (self::allocate($statutoryDiscount, $weights) as $i => $share) {
                $out[$i]['discount_amount'] = $share;
            }
        } elseif ($discountPctHundredths > 0) {
            $manualDiscount = self::rdiv($subtotal * $discountPctHundredths, 10000);
            foreach (self::allocate($manualDiscount, array_column($out, 'gross_amount')) as $i => $share) {
                $out[$i]['discount_amount'] = $share;
            }
        }

        // VAT inside what is still vatable
        $vatable = [];
        foreach ($out as $i => $l) {
            if ($l['invoice_class'] === 'vatable') {
                $vatable[$i] = $l['gross_amount'] - $l['discount_amount'];
            }
        }
        $vatableAmount = array_sum($vatable);
        $vat = self::rdiv($vatableAmount * $vatRateBp, 10000 + $vatRateBp);
        foreach (self::allocate($vat, $vatable) as $i => $share) {
            $out[$i]['vat_amount'] = $share;
        }

        $byClass = ['vatable' => 0, 'exempt' => 0, 'zero_rated' => 0];
        foreach ($out as $i => $l) {
            $out[$i]['net_amount'] = $l['gross_amount'] - $l['discount_amount'] - $l['vat_exempt_amount'];
            $byClass[$l['invoice_class']] += $out[$i]['net_amount'];
        }

        return [
            'lines' => $out,
            'totals' => [
                'subtotal' => $subtotal,
                'discount_amount' => $manualDiscount,
                'sc_pwd_discount_amount' => $statutoryDiscount,
                'vat_exempt_amount' => $vatExempt,
                'total' => array_sum($byClass),
                'vatable_sales' => $vatableAmount - $vat,
                'vat_amount' => $vat,
                'vat_exempt_sales' => $byClass['exempt'],
                'zero_rated_sales' => $byClass['zero_rated'],
            ],
        ];
    }
}
