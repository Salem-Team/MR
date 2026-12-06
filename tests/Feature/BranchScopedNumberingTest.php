<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientFile;
use App\Models\Project;
use App\Models\SystemSetting;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BranchScopedNumberingTest extends TestCase
{
    #[Test]
    public function settlement_file_number_continues_across_branches_by_default(): void
    {
        $this->assertFalse(SystemSetting::resetFileNumberingPerBranch());

        $branchA = Branch::query()->create(['name' => 'فرع أ', 'code' => 'SA', 'is_active' => true]);
        $branchB = Branch::query()->create(['name' => 'فرع ب', 'code' => 'SB', 'is_active' => true]);

        $clientA = Client::query()->create([
            'name' => 'عميل أ',
            'email' => 'sa@test.local',
            'branch_id' => $branchA->id,
        ]);
        $clientB = Client::query()->create([
            'name' => 'عميل ب',
            'email' => 'sb@test.local',
            'branch_id' => $branchB->id,
        ]);

        ClientFile::query()->create(['client_id' => $clientA->id, 'funder_name' => 'أ-1']);
        ClientFile::query()->create(['client_id' => $clientA->id, 'funder_name' => 'أ-2']);

        $firstInBranchB = ClientFile::query()->create([
            'client_id' => $clientB->id,
            'funder_name' => 'ب-1',
        ]);

        $year = (string) now()->year;
        $this->assertSame($year.'-0003', $firstInBranchB->fresh()->file_number);
        $this->assertSame($branchB->id, (int) $firstInBranchB->fresh()->branch_id);
    }

    #[Test]
    public function settlement_file_number_starts_at_one_per_branch_when_enabled(): void
    {
        SystemSetting::instance()->update(['reset_file_numbering_per_branch' => true]);
        SystemSetting::forgetCache();

        $branchA = Branch::query()->create(['name' => 'فرع أ', 'code' => 'SA2', 'is_active' => true]);
        $branchB = Branch::query()->create(['name' => 'فرع ب', 'code' => 'SB2', 'is_active' => true]);

        $clientA = Client::query()->create([
            'name' => 'عميل أ',
            'email' => 'sa2@test.local',
            'branch_id' => $branchA->id,
        ]);
        $clientB = Client::query()->create([
            'name' => 'عميل ب',
            'email' => 'sb2@test.local',
            'branch_id' => $branchB->id,
        ]);

        ClientFile::query()->create(['client_id' => $clientA->id, 'funder_name' => 'أ-1']);
        ClientFile::query()->create(['client_id' => $clientA->id, 'funder_name' => 'أ-2']);

        $firstInBranchB = ClientFile::query()->create([
            'client_id' => $clientB->id,
            'funder_name' => 'ب-1',
        ]);

        $year = (string) now()->year;
        $this->assertSame($year.'-0001', $firstInBranchB->fresh()->file_number);
        $this->assertSame($branchB->id, (int) $firstInBranchB->fresh()->branch_id);
    }

    #[Test]
    public function project_code_continues_across_branches_by_default(): void
    {
        $this->assertFalse(SystemSetting::resetFileNumberingPerBranch());

        $branchA = Branch::query()->create(['name' => 'فرع أ', 'code' => 'PA', 'is_active' => true]);
        $branchB = Branch::query()->create(['name' => 'فرع ب', 'code' => 'PB', 'is_active' => true]);

        $clientA = Client::query()->create([
            'name' => 'عميل أ',
            'email' => 'pa@test.local',
            'branch_id' => $branchA->id,
        ]);
        $clientB = Client::query()->create([
            'name' => 'عميل ب',
            'email' => 'pb@test.local',
            'branch_id' => $branchB->id,
        ]);

        Project::query()->create([
            'name' => 'ملف أ-1',
            'client_id' => $clientA->id,
            'code' => Project::allocateNextCode((int) date('Y'), $branchA->id),
            'status' => 'planning',
            'start_date' => now()->toDateString(),
        ]);
        Project::query()->create([
            'name' => 'ملف أ-2',
            'client_id' => $clientA->id,
            'code' => Project::allocateNextCode((int) date('Y'), $branchA->id),
            'status' => 'planning',
            'start_date' => now()->toDateString(),
        ]);

        $firstInBranchB = Project::query()->create([
            'name' => 'ملف ب-1',
            'client_id' => $clientB->id,
            'code' => Project::allocateNextCode((int) date('Y'), $branchB->id),
            'status' => 'planning',
            'start_date' => now()->toDateString(),
        ]);

        $year = (string) date('Y');
        $this->assertSame('PRJ-'.$year.'-0003', $firstInBranchB->fresh()->code);
        $this->assertSame($branchB->id, (int) $firstInBranchB->fresh()->branch_id);
    }

    #[Test]
    public function project_code_starts_at_one_per_branch_when_enabled(): void
    {
        SystemSetting::instance()->update(['reset_file_numbering_per_branch' => true]);
        SystemSetting::forgetCache();

        $branchA = Branch::query()->create(['name' => 'فرع أ', 'code' => 'PA2', 'is_active' => true]);
        $branchB = Branch::query()->create(['name' => 'فرع ب', 'code' => 'PB2', 'is_active' => true]);

        $clientA = Client::query()->create([
            'name' => 'عميل أ',
            'email' => 'pa2@test.local',
            'branch_id' => $branchA->id,
        ]);
        $clientB = Client::query()->create([
            'name' => 'عميل ب',
            'email' => 'pb2@test.local',
            'branch_id' => $branchB->id,
        ]);

        Project::query()->create([
            'name' => 'ملف أ-1',
            'client_id' => $clientA->id,
            'code' => Project::allocateNextCode((int) date('Y'), $branchA->id),
            'status' => 'planning',
            'start_date' => now()->toDateString(),
        ]);
        Project::query()->create([
            'name' => 'ملف أ-2',
            'client_id' => $clientA->id,
            'code' => Project::allocateNextCode((int) date('Y'), $branchA->id),
            'status' => 'planning',
            'start_date' => now()->toDateString(),
        ]);

        $firstInBranchB = Project::query()->create([
            'name' => 'ملف ب-1',
            'client_id' => $clientB->id,
            'code' => Project::allocateNextCode((int) date('Y'), $branchB->id),
            'status' => 'planning',
            'start_date' => now()->toDateString(),
        ]);

        $year = (string) date('Y');
        $this->assertSame('PRJ-'.$year.'-0001', $firstInBranchB->fresh()->code);
        $this->assertSame($branchB->id, (int) $firstInBranchB->fresh()->branch_id);
    }

    #[Test]
    public function client_settlement_auto_number_follows_system_setting(): void
    {
        SystemSetting::instance()->update(['reset_file_numbering_per_branch' => true]);
        SystemSetting::forgetCache();

        $branchA = Branch::query()->create(['name' => 'فرع أ', 'code' => 'CA', 'is_active' => true]);
        $branchB = Branch::query()->create(['name' => 'فرع ب', 'code' => 'CB', 'is_active' => true]);

        $clientA = Client::query()->create([
            'name' => 'عميل أ',
            'email' => 'ca@test.local',
            'branch_id' => $branchA->id,
            'settlement_funder_name' => 'ممول أ',
        ]);
        $clientA->finalizeSettlementNumbering();

        $clientA2 = Client::query()->create([
            'name' => 'عميل أ2',
            'email' => 'ca2@test.local',
            'branch_id' => $branchA->id,
            'settlement_period' => '2026',
        ]);
        $clientA2->finalizeSettlementNumbering();

        $clientB = Client::query()->create([
            'name' => 'عميل ب',
            'email' => 'cb@test.local',
            'branch_id' => $branchB->id,
            'settlement_activity' => 'نشاط',
        ]);
        $clientB->finalizeSettlementNumbering();

        $year = (string) now()->year;
        $this->assertSame($year.'-0001', $clientA->fresh()->settlement_file_number);
        $this->assertSame($year.'-0002', $clientA2->fresh()->settlement_file_number);
        $this->assertSame($year.'-0001', $clientB->fresh()->settlement_file_number);
        $this->assertSame(1, $clientB->clientFiles()->count());
    }
}
