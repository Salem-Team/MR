<?php

namespace App\Models\Concerns;

use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Builder;

/**
 * اعتماد على مرحلتين: المدير المباشر ثم الموارد البشرية. الحالة تبقى pending بين المرحلتين.
 *
 * يتطلب أعمدة: user_id, status, manager_approved_by, manager_approved_at, approved_by, approved_at, rejection_reason
 * وعلاقة user().
 */
trait TwoStageApproval
{
    public function initializeTwoStageApproval(): void
    {
        $this->mergeFillable(['manager_approved_by', 'manager_approved_at']);
        $this->mergeCasts(['manager_approved_at' => 'datetime']);
    }

    /** المدير المحذوف لا تُرجعه العلاقة فيذهب الطلب للموارد البشرية مباشرة. */
    public function awaitsManager(): bool
    {
        return $this->status === 'pending' && $this->manager_approved_at === null && $this->user?->manager !== null;
    }

    public function canManagerAct(User $actor): bool
    {
        return $this->awaitsManager()
            && ! $actor->isBarredFromOwnRequest($this->user_id)
            && ((int) $this->user->manager_id === (int) $actor->id
                || $actor->hasPermission('hr.requests.approve_as_manager'));
    }

    /** صلاحية الموارد البشرية تُفحص في الكنترولر. */
    public function canHrAct(User $actor): bool
    {
        return $this->status === 'pending' && ! $this->awaitsManager() && ! $actor->isBarredFromOwnRequest($this->user_id);
    }

    public function managerApprove(User $actor): void
    {
        $this->update(['manager_approved_by' => $actor->id, 'manager_approved_at' => now()]);
    }

    public function managerReject(User $actor, ?string $reason): void
    {
        $this->update(['status' => 'rejected', 'approved_by' => $actor->id, 'approved_at' => now(), 'rejection_reason' => $reason]);
    }

    /** طلبات المستخدم نفسه وطلبات مرؤوسيه المباشرين. */
    public function scopeOwnOrTeamOf(Builder $query, User $user): void
    {
        $query->where(fn ($q) => $q->where($this->qualifyColumn('user_id'), $user->id)
            ->orWhereHas('user', fn ($u) => $u->where('manager_id', $user->id)));
    }

    /** المدير إن كان دوره، وإلا أصحاب صلاحية الاعتماد. الرسالة بلا مبالغ. */
    public function notifyNextApprover(string $hrPermission, string $title, string $message, string $url): void
    {
        try {
            if ($this->awaitsManager()) {
                NotificationService::warning($this->user->manager, $title, $message, $url, 'عرض');

                return;
            }
            NotificationService::notifyUsersWithPermission($hrPermission, 'warning', $title, $message, $url, 'عرض', null, $this->user_id);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
