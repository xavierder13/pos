<?php

namespace Tests\Feature\Reports;

use App\Services\Sales\LocalDay;
use Illuminate\Support\Str;
use Tests\Feature\ApiTestCase;
use Tests\Feature\Sales\SalesTestSetup;

class ReportTest extends ApiTestCase
{
    use SalesTestSetup;

    public function test_sales_report_nets_returns_and_lists_voids_apart(): void
    {
        $this->setUpStore();
        $this->actingAsAdmin();
        $this->openShift();
        $a = $this->postJson('/api/sales', $this->ticket([[$this->milk, 2]], [['method' => 'cash', 'amount' => 23000]]))->json('data');
        $this->postJson('/api/sales', $this->ticket([[$this->coffee, 1]], [['method' => 'card', 'amount' => 12000]]))->assertCreated();
        $v = $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'cash', 'amount' => 8900]]))->json('data');
        $this->postJson("/api/sales/{$v['id']}/void", ['reason' => 'mistake'])->assertOk();
        $this->postJson("/api/sales/{$a['id']}/returns", ['id' => (string) Str::ulid(), 'terminal_id' => $this->till->id, 'reason' => 'x',
            'refund_method' => 'cash', 'lines' => [['sale_line_id' => $a['lines'][0]['id'], 'quantity' => 1]]])->assertCreated();
        $this->postJson('/api/sales', $this->ticket([[$this->eggs, 1]], [['method' => 'cash', 'amount' => 10800]],
            ['statutory' => ['type' => 'senior', 'id_no' => 'S1', 'name' => 'Lolo']]))->assertCreated();

        $today = LocalDay::today();
        $r = $this->getJson("/api/reports/sales?date_from={$today}&date_to={$today}")->assertOk()->json('data');

        $this->assertSame(3, $r['summary']['sales_count']);
        $this->assertSame(1, $r['summary']['voids_count']);
        $this->assertSame(8900, $r['summary']['voids_total']);
        $this->assertSame(11500, $r['summary']['returns_total']);
        $this->assertSame(23000 + 12000 + 10800 - 11500, $r['summary']['net_sales']);
        $this->assertSame(['method' => 'card', 'count' => 1, 'taken' => 12000, 'refunded' => 0, 'net' => 12000], $r['by_payment'][0]);
        $this->assertEquals(1, collect($r['by_product'])->firstWhere('product_id', $this->milk->id)['quantity']);
        $this->assertCount(1, $r['statutory']);
        $this->assertSame(2700, $r['statutory'][0]['discount']);
        $this->assertSame($today, $r['by_day'][0]['day']);

        $this->getJson('/api/reports/today')->assertOk()->assertJsonPath('data.summary.sales_count', 3);
    }

    public function test_permissions_and_range(): void
    {
        $this->actingAsUserWith(['register-use']);
        $this->getJson('/api/reports/sales?date_from=2026-01-01&date_to=2026-01-31')->assertStatus(403);
        $this->getJson('/api/reports/today')->assertOk();

        $this->actingAsUserWith(['report-view']);
        $this->getJson('/api/reports/sales?date_from=2026-02-01&date_to=2026-01-01')->assertStatus(422);
        $this->getJson('/api/reports/sales?date_from=2024-01-01&date_to=2026-01-01')->assertStatus(422);
    }

    public function test_bir_exports_list_every_document_and_running_grand_totals(): void
    {
        $this->setUpStore();
        $this->actingAsAdmin();
        $this->openShift();
        $a = $this->postJson('/api/sales', $this->ticket([[$this->milk, 1]], [['method' => 'cash', 'amount' => 11500]]))->json('data');
        $v = $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'card', 'amount' => 8900, 'reference' => 'AP1']]))->json('data');
        $this->postJson("/api/sales/{$v['id']}/void", ['reason' => 'wrong item'])->assertOk();
        $this->postJson("/api/sales/{$a['id']}/returns", ['id' => (string) Str::ulid(), 'terminal_id' => $this->till->id, 'reason' => 'spoiled',
            'refund_method' => 'cash', 'lines' => [['sale_line_id' => $a['lines'][0]['id'], 'quantity' => 1]]])->assertCreated();
        $today = LocalDay::today();

        $journal = $this->get("/api/reports/journal?date_from={$today}&date_to={$today}")->assertOk()->streamedContent();
        $rows = array_map('str_getcsv', array_filter(explode("\n", trim($journal))));
        $this->assertSame('Document no.', $rows[0][5]);
        $this->assertCount(4, $rows);   // header + sale + voided sale + return
        $this->assertSame(['Completed', 'Voided', 'Completed'], array_column(array_slice($rows, 1), 7));
        $this->assertSame('wrong item', $rows[2][26]);
        $this->assertStringContainsString('card 89.00 (AP1)', $rows[2][25]);

        $daily = array_map('str_getcsv', array_filter(explode("\n", trim($this->get("/api/reports/daily-sales?date_from={$today}&date_to={$today}")->streamedContent()))));
        $this->assertCount(2, $daily);
        [$d, $code, , $first, $last, $begin, $end] = $daily[1];
        $this->assertSame(['MAIN01', 'MAIN01-00000001', 'MAIN01-00000002', '0.00', '204.00'], [$code, $first, $last, $begin, $end]);
        $this->assertSame('0.00', $daily[1][13]);   // net: 115 − 115 returned (void apart)

        $this->actingAsUserWith(['register-use']);
        $this->get("/api/reports/journal?date_from={$today}&date_to={$today}")->assertStatus(403);
    }
}
