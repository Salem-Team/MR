<?php

namespace App\Observers;

use App\Models\Contract;
use App\Services\Dashboard\DashboardEventFeedRecorder;

final class DashboardEventFeedContractObserver
{
    public function __construct(
        private readonly DashboardEventFeedRecorder $recorder
    ) {}

    public function saved(Contract $contract): void
    {
        if (! $contract->wasRecentlyCreated) {
            $watched = ['status', 'subject', 'title', 'contract_number', 'client_id', 'value'];
            if (! $contract->wasChanged($watched)) {
                return;
            }
        }

        $this->recorder->recordContract($contract);
    }
}
