<?php

namespace App\Observers;

use App\Models\Contract;
use App\Services\Dashboard\TenantWorkCounterAdjustmentService;

class ContractWorkCounterObserver
{
    public function __construct(
        private readonly TenantWorkCounterAdjustmentService $adjustment
    ) {}

    public function created(Contract $contract): void
    {
        $this->adjustment->applyContractTransition(null, $contract);
    }

    public function updated(Contract $contract): void
    {
        if ($contract->wasChanged('deleted_at')) {
            return;
        }
        if (! $contract->wasChanged('status') && ! $contract->wasChanged('value')) {
            return;
        }
        if ($contract->deleted_at !== null) {
            return;
        }

        $before = new Contract;
        $before->forceFill(array_merge($contract->getRawOriginal(), ['id' => $contract->id]));
        $this->adjustment->applyContractTransition($before, $contract);
    }

    public function deleting(Contract $contract): void
    {
        $after = $contract->replicate();
        $after->deleted_at = $after->deleted_at ?? now();
        $this->adjustment->applyContractTransition($contract, $after);
    }

    public function restored(Contract $contract): void
    {
        $before = $contract->replicate();
        $before->deleted_at = now();
        $this->adjustment->applyContractTransition($before, $contract);
    }
}
