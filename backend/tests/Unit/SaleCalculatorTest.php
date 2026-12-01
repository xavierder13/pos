<?php

namespace Tests\Unit;

use App\Services\Sales\SaleCalculator;
use App\Support\Money;
use PHPUnit\Framework\TestCase;

// The sale maths. The register's src/utils/saleMath.js must give the same numbers for these cases.
class SaleCalculatorTest extends TestCase
{
    private const VAT = ['vat_registered' => true, 'vat_rate_bp' => 1200, 'sc_pwd_discount_bp' => 2000];

    private function line(int $price, string $qty = '1', string $class = 'vatable', bool $eligible = true): array
    {
        return ['price' => $price, 'quantity' => $qty, 'tax_class' => $class, 'sc_pwd_eligible' => $eligible];
    }

    public function test_vat_inclusive_sale_with_a_percent_discount(): void
    {
        // ₱120 vatable + ₱135 VAT-exempt, 10 % off
        $r = SaleCalculator::compute([$this->line(12000), $this->line(13500, '1', 'exempt')], '10', false, self::VAT);

        $this->assertSame(['subtotal' => 25500, 'discount_amount' => 2550, 'statutory_discount' => 0, 'vat_exemption' => 0,
            'vat_amount' => 1157, 'vatable_sales' => 9643, 'exempt_sales' => 12150, 'zero_rated_sales' => 0, 'total' => 22950], $r['totals']);
        $this->assertSame([1200, 1350], array_column($r['lines'], 'discount_amount'));
    }

    public function test_senior_discount_removes_vat_then_takes_twenty_percent(): void
    {
        // ₱120 coffee for a senior: 120 / 1.12 = 107.14; − 20 % (21.43) = 85.71
        $r = SaleCalculator::compute([$this->line(12000)], '0', true, self::VAT);

        $this->assertSame(1286, $r['totals']['vat_exemption']);
        $this->assertSame(2143, $r['totals']['statutory_discount']);
        $this->assertSame(8571, $r['totals']['total']);
        $this->assertSame(8571, $r['totals']['exempt_sales']);
        $this->assertSame(0, $r['totals']['vat_amount']);
    }

    public function test_only_eligible_lines_get_the_statutory_discount_and_others_keep_vat(): void
    {
        // coffee (eligible) + dish soap ₱89 (not eligible), senior
        $r = SaleCalculator::compute([$this->line(12000), $this->line(8900, '1', 'vatable', false)], '0', true, self::VAT);

        $this->assertSame(8571 + 8900, $r['totals']['total']);
        $this->assertSame(954, $r['totals']['vat_amount']);          // 8900 × 12 / 112
        $this->assertSame(8900 - 954, $r['totals']['vatable_sales']);
        $this->assertSame(8571, $r['totals']['exempt_sales']);
        $this->assertSame(0, $r['lines'][1]['statutory_discount']);
    }

    public function test_weighed_quantities_and_lines_add_up_exactly(): void
    {
        $r = SaleCalculator::compute([$this->line(16500, '1.235'), $this->line(333, '3'), $this->line(101, '7')], '12.5', false, self::VAT);

        $this->assertSame(20378, $r['lines'][0]['gross']);              // 165.00 × 1.235 = 203.775 → 203.78
        foreach (['discount_amount', 'vat_amount', 'net_total'] as $f) {
            $key = $f === 'net_total' ? 'total' : $f;
            $this->assertSame($r['totals'][$key], array_sum(array_column($r['lines'], $f)), $f);
        }
    }

    public function test_non_vat_store_shows_no_vat(): void
    {
        $r = SaleCalculator::compute([$this->line(12000)], '0', true, ['vat_registered' => false] + self::VAT);

        $this->assertSame(0, $r['totals']['vat_amount']);
        $this->assertSame(0, $r['totals']['vat_exemption']);
        $this->assertSame(2400, $r['totals']['statutory_discount']);
        $this->assertSame(9600, $r['totals']['total']);
    }

    public function test_allocate_never_exceeds_a_share_and_sums_exactly(): void
    {
        $this->assertSame([1, 1, 0, 0], array_values(Money::allocate(2, [1, 1, 1, 1])));
        $this->assertSame([34, 33, 33], array_values(Money::allocate(100, [1, 1, 1])));
        $this->assertSame(0, array_sum(Money::allocate(0, [5, 5])));
    }
}
