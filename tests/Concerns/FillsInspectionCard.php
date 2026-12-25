<?php

namespace Tests\Concerns;

use App\Models\Client;
use App\Services\InspectionCardService;

trait FillsInspectionCard
{
    private function fillCard(Client $c): void
    {
        app(InspectionCardService::class)->save($c, [
            'client_phone' => $c->phone ?: '01000000000', 'address' => 'القاهرة', 'area' => '100', 'location' => 'المقطم',
            'visit_at' => '2027-01-02 11:00', 'engineer_name' => 'مهندس', 'engineer_phone' => '01000000001',
        ]);
    }
}
