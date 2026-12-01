<?php

namespace App\Services\Sales;

use App\Support\Money;

/**
 * The sale's amounts, computed in ONE place (pos-domain invariant 4). The register runs the same
 * algorithm (frontend src/utils/saleMath.js → computeSale); change both together.
 *
 * Prices are VAT-inclusive (PH). Lines split into two groups:
 * - statutory: when the sale has a senior / PWD discount, the lines whose product qualifies. Their VAT
 *   is removed (vatable lines, VAT-registered store) and the statutory % is taken off the net: per
 *   group, rounded once, then spread over the lines. They become VAT-exempt sales.
 * - regular: everything else. The sale's % discount is taken off their gross (rounded once, spread
 *   over the lines), then VAT = vatable × rate / (1 + rate), rounded once and spread.
 * Every split uses Money::allocate (largest remainder), so lines add up exactly to the totals.
 * A non-VAT store (vat_registered false) has no VAT, no VAT exemption and no class buckets.
 */
final class SaleCalculator
{
    /**
     * @param  array<int, array{price:int, quantity:string, tax_class:string, sc_pwd_eligible:bool}>  $lines
     * @param  array{vat_registered:bool, vat_rate_bp:int, sc_pwd_discount_bp:int}  $settings
     * @return array{lines: array<int, array<string, int>>, totals: array<string, int>}
     */
    public static function compute(array $lines, string $discountPct, bool $statutory, array $settings): array
    {
        $vat = (bool) $settings['vat_registered'];
        $rate = (int) $settings['vat_rate_bp'];
        $out = [];
        foreach ($lines as $i => $l) {
            $gross = Money::lineGross((int) $l['price'], (string) $l['quantity']);
            $out[$i] = ['gross' => $gross, 'discount_amount' => 0, 'statutory_discount' => 0, 'vat_exemption' => 0, 'vat_amount' => 0, 'net_total' => $gross];
        }

        $isStatutory = fn ($i) => $statutory && $lines[$i]['sc_pwd_eligible'];
        $regular = array_filter(array_keys($lines), fn ($i) => ! $isStatutory($i));
        $statutoryLines = array_filter(array_keys($lines), $isStatutory);

        // ── regular lines: % discount, then VAT ──
        $pctHundredths = (int) bcmul($discountPct, '100', 0);
        $regularGross = array_sum(array_map(fn ($i) => $out[$i]['gross'], $regular));
        $discount = Money::mulDiv($regularGross, $pctHundredths, 10000);
        foreach (Money::allocate($discount, self::weights($out, $regular, 'gross')) as $i => $part) {
            $out[$i]['discount_amount'] = $part;
            $out[$i]['net_total'] = $out[$i]['gross'] - $part;
        }
        if ($vat) {
            $vatable = array_values(array_filter($regular, fn ($i) => $lines[$i]['tax_class'] === 'vatable'));
            $vatableNet = array_sum(array_map(fn ($i) => $out[$i]['net_total'], $vatable));
            $tax = Money::mulDiv($vatableNet, $rate, 10000 + $rate);
            foreach (Money::allocate($tax, self::weights($out, $vatable, 'net_total')) as $i => $part) {
                $out[$i]['vat_amount'] = $part;
            }
        }

        // ── statutory lines: VAT out (vatable, VAT store), then senior / PWD % off ──
        $scBp = (int) $settings['sc_pwd_discount_bp'];
        $withVat = $vat ? array_values(array_filter($statutoryLines, fn ($i) => $lines[$i]['tax_class'] === 'vatable')) : [];
        $withoutVat = array_values(array_diff($statutoryLines, $withVat));

        $gross = array_sum(array_map(fn ($i) => $out[$i]['gross'], $withVat));
        $base = Money::mulDiv($gross, 10000, 10000 + $rate);
        foreach (Money::allocate($gross - $base, self::weights($out, $withVat, 'gross')) as $i => $part) {
            $out[$i]['vat_exemption'] = $part;
        }
        foreach (Money::allocate(Money::mulDiv($base, $scBp, 10000), self::weights($out, $withVat, 'gross')) as $i => $part) {
            $out[$i]['statutory_discount'] = $part;
        }
        $gross = array_sum(array_map(fn ($i) => $out[$i]['gross'], $withoutVat));
        foreach (Money::allocate(Money::mulDiv($gross, $scBp, 10000), self::weights($out, $withoutVat, 'gross')) as $i => $part) {
            $out[$i]['statutory_discount'] = $part;
        }
        foreach ($statutoryLines as $i) {
            $out[$i]['net_total'] = $out[$i]['gross'] - $out[$i]['vat_exemption'] - $out[$i]['statutory_discount'];
        }

        return ['lines' => $out, 'totals' => self::totals($out, array_map(
            fn ($i) => ['tax_class' => $lines[$i]['tax_class'], 'statutory' => $isStatutory($i)],
            array_combine(array_keys($lines), array_keys($lines)),
        ), $vat)];
    }

    /**
     * Sale totals from its lines: sums, and the invoice's VAT buckets (VATable sales are net of VAT;
     * statutory lines are VAT-exempt sales). Also used for returns, whose lines are slices of the sold ones.
     *
     * @param  array<int|string, array<string, int>>  $amounts
     * @param  array<int|string, array{tax_class:string, statutory:bool}>  $kinds
     * @return array<string, int>
     */
    public static function totals(array $amounts, array $kinds, bool $vatRegistered): array
    {
        $t = ['subtotal' => 0, 'discount_amount' => 0, 'statutory_discount' => 0, 'vat_exemption' => 0, 'vat_amount' => 0,
            'vatable_sales' => 0, 'exempt_sales' => 0, 'zero_rated_sales' => 0, 'total' => 0];
        foreach ($amounts as $i => $a) {
            $t['subtotal'] += $a['gross'];
            $t['discount_amount'] += $a['discount_amount'];
            $t['statutory_discount'] += $a['statutory_discount'];
            $t['vat_exemption'] += $a['vat_exemption'];
            $t['vat_amount'] += $a['vat_amount'];
            $t['total'] += $a['net_total'];
            if (! $vatRegistered) {
                continue;
            }
            $kind = $kinds[$i];
            match (true) {
                $kind['statutory'] && $kind['tax_class'] !== 'zero_rated', $kind['tax_class'] === 'exempt' => $t['exempt_sales'] += $a['net_total'],
                $kind['tax_class'] === 'zero_rated' => $t['zero_rated_sales'] += $a['net_total'],
                default => $t['vatable_sales'] += $a['net_total'] - $a['vat_amount'],
            };
        }

        return $t;
    }

    /**
     * @param  array<int, array<string, int>>  $out
     * @param  array<int, int>  $keys
     * @return array<int, int>
     */
    private static function weights(array $out, array $keys, string $field): array
    {
        $w = [];
        foreach ($keys as $i) {
            $w[$i] = $out[$i][$field];
        }

        return $w;
    }
}
