<?php

namespace App\Services\Work;

use App\Models\ClientActivity;
use App\Models\Contract;
use App\Models\Project;
use App\Models\ProjectBoq;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * فتح مشروع من عقد تنفيذ موقّع. لا ينشئ فاتورة أولية: التحصيل من جدول دفعات العقد.
 */
class ProjectFromContractService
{
    public function isEligible(Contract $contract): bool
    {
        return $contract->status === 'active'
            && filled($contract->execution_type)
            && $contract->client_id !== null
            && $contract->project_id === null;
    }

    public function create(Contract $contract, ?int $actorId): Project
    {
        $project = DB::transaction(function () use ($contract, $actorId): Project {
            $locked = Contract::query()->lockForUpdate()->findOrFail($contract->getKey());

            if (! $this->isEligible($locked)) {
                throw ValidationException::withMessages([
                    'contract' => 'لا يمكن فتح مشروع: العقد يجب أن يكون نشطاً، له نوع تنفيذ وعميل، وغير مربوط بمشروع.',
                ]);
            }

            $branchId = \App\Models\Client::branchIdForClient((int) $locked->client_id);
            $project = Project::create([
                ...Project::siteOf($locked->client),
                'tenant_id' => $locked->tenant_id,
                'code' => Project::allocateNextCode((int) date('Y'), $branchId),
                'name' => mb_substr((string) ($locked->title ?: $locked->subject), 0, 255),
                'client_id' => $locked->client_id,
                'branch_id' => $branchId,
                'currency' => $locked->currency ?: 'EGP',
                'start_date' => $locked->start_date ?? today(),
                'end_date' => $locked->end_date,
                'budget' => ['fees' => 0, 'honorarium' => 0, 'total' => (float) $locked->value],
                'status' => 'planning',
                'created_by' => $actorId,
            ]);

            $locked->project_id = $project->id;
            $locked->saveQuietly();
            $locked->invoices()->whereNull('project_id')->update(['project_id' => $project->id]);

            // المقايسة المسعّرة تنزل على المشروع فور فتحه. عميل بأكثر من مشروع: مقايسته واحدة ولا نعرف لأيهما، فتُجمَّد يدوياً
            $boq = $project->client?->boq()->with('items')->first();
            if ($boq && $boq->totals()['subtotal'] > 0 && Project::query()->where('client_id', $project->client_id)->count() === 1) {
                ProjectBoq::freezeFor($project, $actorId);
            }

            ClientActivity::log(
                $locked->client_id,
                $actorId,
                'project_created',
                'تم إنشاء مشروع: '.$project->name.' ('.$project->code.')',
                'Project',
                $project->id,
                null,
                $project->name
            );

            return $project;
        });

        $contract->setAttribute('project_id', $project->id);
        $contract->syncOriginalAttribute('project_id');

        return $project;
    }
}
