<?php

namespace Tests\Feature\Erp;

use App\Http\Controllers\Admin\RegisterReportController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Reports: one page per report, each card opens for the person who sees it, registers agree with the books. */
class ReportsTest extends TestCase
{
    /** @dataProvider roles */
    public function test_every_card_on_the_hub_opens_for_that_person(string $email): void
    {
        $html = $this->as($email)->get('/admin/reports')->assertOk()->getContent();
        preg_match_all('#<a href="(http[^"]+)" class="ins-report-card"#', $html, $m);
        $this->assertNotEmpty($m[1], "$email sees no reports");
        foreach ($m[1] as $url) {
            $path = parse_url($url, PHP_URL_PATH);
            $this->assertSame(200, $this->statusAs($email, $path), "$email: card $path does not open");
        }
    }

    public static function roles(): array
    {
        return ['admin' => ['admin@test.com'], 'director' => ['director@test.com'], 'accounts' => ['accounts@test.com'],
            'project manager' => ['pm@test.com'], 'purchase' => ['purchase@test.com'], 'sales' => ['sales@test.com']];
    }

    public function test_the_hub_lists_each_report_once(): void
    {
        $html = $this->as('admin@test.com')->get('/admin/reports')->getContent();
        preg_match_all('#<a href="(http[^"]+)" class="ins-report-card"#', $html, $m);
        $this->assertSame(count($m[1]), count(array_unique($m[1])), 'A report appears twice on the hub');
    }

    public function test_old_duplicate_reports_redirect_to_the_ledger_based_ones(): void
    {
        $this->as('admin@test.com');
        foreach (['/admin/reports/balance-sheet' => '/admin/accounts/balance-sheet', '/admin/reports/profit-loss' => '/admin/accounts/profit-loss',
                     '/admin/reports/outstanding' => '/admin/collections', '/admin/reports/aging-report' => '/admin/collections',
                     '/admin/reports/cashflow' => '/admin/accounts/bank-book', '/admin/reports/tax-summary' => '/admin/tax/gst-summary',
                     '/admin/reports/revenue-chart' => '/admin/reports/year-comparison'] as $old => $new) {
            $this->assertSame($new, parse_url($this->get($old)->assertRedirect()->headers->get('Location'), PHP_URL_PATH), $old);
        }
    }

    public function test_registers_agree_with_the_books(): void
    {
        $this->as('admin@test.com');
        $req = Request::create('/x', 'GET', ['from' => '2026-04-01', 'to' => today()->toDateString()]);
        $c = app(RegisterReportController::class);
        $gl = fn (array $keys, array $types, int $sign) => round($sign * (float) DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')->whereIn('a.system_key', $keys)->whereIn('e.voucher_type', $types)
            ->whereBetween('e.entry_date', ['2026-04-01', today()->toDateString()])->sum(DB::raw('l.credit - l.debit')), 2);

        $sales = $c->sales($req)->getData();
        $gst = $sales['rows']->sum('cgst') + $sales['rows']->sum('sgst') + $sales['rows']->sum('igst');
        $this->assertEqualsWithDelta($gl(['output_cgst', 'output_sgst', 'output_igst'], ['sales', 'credit_note'], 1), $gst, 0.05, 'Sales register GST vs output GST');
        $this->assertEqualsWithDelta($gl(['revenue_contract', 'revenue_goods'], ['sales', 'credit_note'], 1), $sales['tie']['revenue'], 1, 'Register taxable less advance bills vs revenue');

        $p = $c->purchases($req)->getData()['rows'];
        $this->assertEqualsWithDelta($gl(['input_cgst', 'input_sgst', 'input_igst'], ['purchase'], -1), $p->sum('cgst') + $p->sum('sgst') + $p->sum('igst'), 0.05, 'Purchase register vs input GST');
    }

    public function test_reports_menu_has_no_duplicate_links(): void
    {
        $html = $this->as('admin@test.com')->get('/admin/reports')->getContent();
        preg_match('#<strong>All reports</strong></a></li>(.*?)</ul>#s', $html, $m);
        preg_match_all('#href="([^"]+)"#', $m[1] ?? '', $links);
        $this->assertSame(count($links[1]), count(array_unique($links[1])));
        foreach (['reports/balance-sheet', 'reports/outstanding', 'reports/cashflow', 'reports/tax-summary', 'reports/revenue-chart', 'reports/financial-summary', 'reports/aging-report'] as $old) {
            $this->assertStringNotContainsString($old, $m[1] ?? '', "Menu still links the merged report $old");
        }
    }
}
