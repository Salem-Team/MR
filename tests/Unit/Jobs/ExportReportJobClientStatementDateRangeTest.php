<?php

namespace Tests\Unit\Jobs;

use App\Services\Finance\FinanceReportFileGenerator;
use App\Services\Finance\ReportService;
use Carbon\Carbon;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * يضمن أن تصدير كشف حساب العميل يستخدم نطاق التواريخ من الطلب وليس period_id الافتراضي.
 */
class ExportReportJobClientStatementDateRangeTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    #[Test]
    public function client_statement_export_prefers_explicit_dates_over_period_id(): void
    {
        $stubData = [
            'client' => [
                'id' => 7,
                'name' => 'Test',
                'company' => null,
                'email' => null,
                'phone' => null,
                'address' => null,
            ],
            'start_date' => '2026-03-01',
            'end_date' => '2026-03-31',
            'opening_balance' => 0.0,
            // حركة واحدة على الأقل: المولّد يرفض التصدير الفارغ فلا يُنتج ملفاً
            'transactions' => [[
                'date' => '2026-03-15',
                'type' => 'invoice',
                'reference' => 'INV-1',
                'description' => 'فاتورة اختبار',
                'debit' => 100.0,
                'credit' => 0.0,
                'balance' => 100.0,
            ]],
            'total_debit' => 100.0,
            'total_credit' => 0.0,
            'closing_balance' => 100.0,
        ];

        $mock = Mockery::mock(ReportService::class);
        $mock->shouldReceive('forBranch')->with(null)->andReturnSelf();
        $mock->shouldReceive('getClientStatement')
            ->once()
            ->with(
                7,
                Mockery::on(static fn (?Carbon $d) => $d && $d->toDateString() === '2026-03-01'),
                Mockery::on(static fn (?Carbon $d) => $d && $d->toDateString() === '2026-03-31'),
            )
            ->andReturn($stubData);

        $result = (new FinanceReportFileGenerator($mock))->generateFromParams([
            'report_type' => 'client-statement',
            'format' => 'xlsx',
            'period_id' => 424242,
            'start_date' => '2026-03-01',
            'end_date' => '2026-03-31',
            'client_id' => 7,
        ]);

        $path = $result['path'] ?? null;
        $this->assertNotNull($path);
        $this->assertFileExists($path);
        @unlink($path);
    }
}
