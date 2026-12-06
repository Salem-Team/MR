<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Client;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientGlobalSortOrderTest extends TestCase
{
    #[Test]
    public function new_clients_receive_global_sequential_numbers(): void
    {
        $branchA = Branch::query()->create(['name' => 'فرع أ', 'code' => 'GA', 'is_active' => true]);
        $branchB = Branch::query()->create(['name' => 'فرع ب', 'code' => 'GB', 'is_active' => true]);

        Client::query()->create([
            'name' => 'عميل 1',
            'email' => 'g1@test.local',
            'branch_id' => $branchA->id,
        ]);
        Client::query()->create([
            'name' => 'عميل 2',
            'email' => 'g2@test.local',
            'branch_id' => $branchA->id,
        ]);

        $third = Client::query()->create([
            'name' => 'عميل 3',
            'email' => 'g3@test.local',
            'branch_id' => $branchB->id,
        ]);

        $this->assertSame(3, $third->fresh()->client_number);
        $this->assertSame(2, (int) $third->fresh()->sort_order);
    }

    #[Test]
    public function deleting_client_resequences_globally_without_cross_branch_collisions(): void
    {
        $branchA = Branch::query()->create(['name' => 'فرع أ', 'code' => 'GA2', 'is_active' => true]);
        $branchB = Branch::query()->create(['name' => 'فرع ب', 'code' => 'GB2', 'is_active' => true]);

        $first = Client::query()->create([
            'name' => 'أ-1',
            'email' => 'del-g1@test.local',
            'branch_id' => $branchA->id,
        ]);
        $second = Client::query()->create([
            'name' => 'أ-2',
            'email' => 'del-g2@test.local',
            'branch_id' => $branchA->id,
        ]);
        $third = Client::query()->create([
            'name' => 'ب-1',
            'email' => 'del-g3@test.local',
            'branch_id' => $branchB->id,
        ]);

        $first->delete();

        $this->assertSame(1, $second->fresh()->client_number);
        $this->assertSame(2, $third->fresh()->client_number);

        $collisions = Client::query()
            ->whereNull('deleted_at')
            ->select('sort_order')
            ->groupBy('sort_order')
            ->havingRaw('COUNT(*) > 1')
            ->count();

        $this->assertSame(0, $collisions);
    }
}
