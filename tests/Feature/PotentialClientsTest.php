<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Services\ClientService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PotentialClientsTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_is_potential_until_the_visit_stage(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $client = Client::create(['tenant_id' => \App\Models\Tenant::query()->value('id'), 'name' => 'Lead', 'status' => 'prospect']);
        $list = fn (mixed $bucket) => tap(Client::query(), fn ($q) => ClientService::applyBucket($q, $bucket))->whereKey($client->id)->exists();

        $this->assertTrue($list('1'));
        $this->assertTrue($list(null), 'بلا مستخدم مقيد: صفحة العملاء تعرض الجميع');
        $this->assertTrue($list('all'));

        ClientAssignment::query()->where('client_id', $client->id)->update(['completed_at' => now()]);
        $this->assertTrue($list('1'), 'خسارة قبل المعاينة تبقى في المحتملين');

        ClientAssignment::query()->where('client_id', $client->id)->first()->replicate()->fill(['stage' => 'visit', 'completed_at' => null])->save();
        $this->assertFalse($list('1'));
        $this->assertTrue($list(null));

        ClientAssignment::query()->where('client_id', $client->id)->delete();
        $this->assertTrue($list(null), 'عميل بلا رحلة (استيراد) عميل عادي');
    }
}
