<?php

namespace Tests\Unit\Sales;

use App\Services\Sales\SaleCalculator;
use PHPUnit\Framework\TestCase;

// The same cases are pinned for the register's copy (frontend/src/pages/register/saleMath.js):
// change both together.
class SaleCalculatorTest extends TestCase
{
    private const VAT = 1200;

    private function line(int $price, string $qty, string $class = 'vatable', bool $eligible = false): array
    {
        return ['unit_price' => $price, 'quantity' => $qty, 'tax_class' => $class, 'eligible' => $eligible];
    }

    public function test_vat_breakdown_without_discount(): void
    {
        $r = SaleCalculator::compute([$this->line(11200, '1'), $this->line(5000, '2', 'exempt')], self::VAT);

        $this->assertSame(21200, $r['totals']['subtotal']);
        $this->assertSame(1200, $r['totals']['vat_amount']);
        $this->assertSame(10000, $r['totals']['vatable_sales']);
        $this->assertSame(10000, $r['totals']['vat_exempt_sales']);
        $this->assertSame(21200, $r['totals']['total']);
    }

    public function test_senior_discount_removes_vat_then_takes_twenty_percent(): void
    {
        $r = SaleCalculator::compute([$this->line(11200, '1', 'vatable', true), $this->line(5600, '1')], self::VAT, 0,
            ['rate_bp' => 2000, 'vat_exempt' => true]);
        $t = $r['totals'];

        $this->assertSame(1200, $t['vat_exempt_amount']);      // 112.00 → 100.00 net of VAT
        $this->assertSame(2000, $t['sc_pwd_discount_amount']); // 20 % of 100.00
        $this->assertSame(8000, $t['vat_exempt_sales']);
        $this->assertSame(600, $t['vat_amount']);              // only the non-eligible line keeps VAT
        $this->assertSame(5000, $t['vatable_sales']);
        $this->assertSame(13600, $t['total']);
        $this->assertSame('exempt', $r['lines'][0]['invoice_class']);
        $this->assertTrue($r['lines'][0]['sc_pwd_applied']);
        $this->assertSame(8000, $r['lines'][0]['net_amount']);
    }

    public function test_manual_discount_is_rounded_once_and_spread(): void
    {
        $r = SaleCalculator::compute([$this->line(10000, '1'), $this->line(5000, '1', 'exempt')], self::VAT, 1000);
        $t = $r['totals'];

        $this->assertSame(1500, $t['discount_amount']);
        $this->assertSame([1000, 500], array_column($r['lines'], 'discount_amount'));
        $this->assertSame(964, $t['vat_amount']);              // 9000 × 12/112 = 964.29
        $this->assertSame(8036, $t['vatable_sales']);
        $this->assertSame(4500, $t['vat_exempt_sales']);
        $this->assertSame(13500, $t['total']);
        $this->assertSame($t['total'], array_sum(array_column($r['lines'], 'net_amount')));
    }

    public function test_senior_discount_over_mixed_tax_classes(): void
    {
        $r = SaleCalculator::compute([
            $this->line(11200, '1', 'vatable', true), $this->line(5000, '1', 'exempt', true),
            $this->line(3000, '1', 'zero_rated', true), $this->line(5600, '1'),
        ], self::VAT, 0, ['rate_bp' => 2000, 'vat_exempt' => true]);
        $t = $r['totals'];

        $this->assertSame(1200, $t['vat_exempt_amount']);
        $this->assertSame(3600, $t['sc_pwd_discount_amount']);   // 20 % of 100.00 + 50.00 + 30.00
        $this->assertSame([2000, 1000, 600, 0], array_column($r['lines'], 'discount_amount'));
        $this->assertSame(12000, $t['vat_exempt_sales']);
        $this->assertSame(2400, $t['zero_rated_sales']);
        $this->assertSame(600, $t['vat_amount']);
        $this->assertSame(5000, $t['vatable_sales']);
        $this->assertSame(20000, $t['total']);
    }

    public function test_allocation_and_rounding_helpers(): void
    {
        $this->assertSame([4, 3, 3], SaleCalculator::allocate(10, [1, 1, 1]));
        $this->assertSame([1, 0, 0], SaleCalculator::allocate(1, [1, 1, 0]));
        $this->assertSame([7 => 2, 9 => 1], SaleCalculator::allocate(3, [7 => 5, 9 => 3]));
        $this->assertSame(3330, SaleCalculator::gross(9999, '0.333'));
        $this->assertSame(1, SaleCalculator::rdiv(1, 2));
        $this->assertSame(0, SaleCalculator::rdiv(1, 3));
    }
}
