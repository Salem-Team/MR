<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeaveResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'leave_type_id' => $this->leave_type_id,
            'start_date' => $this->start_date?->format('Y-m-d'),
            'end_date' => $this->end_date?->format('Y-m-d'),
            'total_days' => $this->total_days,
            'reason' => $this->reason,
            'attachment' => $this->attachment,
            'status' => $this->status,
            'status_label' => $this->status_label, // Accessor
            'is_paid' => (bool) $this->is_paid,
            'rejected_reason' => $this->rejection_reason, // Frontend expects rejection_reason
            'rejection_reason' => $this->rejection_reason,
            'admin_notes' => $this->admin_notes,
            'awaits_manager' => $this->resource->awaitsManager(),
            'can_manager_approve' => $request->user() !== null && $this->resource->canManagerAct($request->user()),
            'can_hr_approve' => $request->user() !== null && $request->user()->hasPermission('hr.leaves.approve') && $this->resource->canHrAct($request->user()),
            'replaces_leave_id' => $this->resource->replaces_leave_id,
            'pending_change_id' => $this->resource->pendingChange?->id,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),

            // Relationships
            'user' => $this->whenLoaded('user', function () {
                return $this->user ? [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'email' => $this->user->email,
                    'phone' => $this->user->phone,
                    'employee_code' => $this->user->employee_code,
                    'profile_picture' => $this->user->profile_picture,
                ] : null;
            }),

            'leaveType' => $this->whenLoaded('leaveType', function () {
                return $this->leaveType ? [
                    'id' => $this->leaveType->id,
                    'name' => $this->leaveType->name,
                    'name_ar' => $this->leaveType->name_ar,
                    'color' => $this->leaveType->color,
                ] : null;
            }),

            'approver' => $this->whenLoaded('approver', function () {
                return $this->approver ? [
                    'id' => $this->approver->id,
                    'name' => $this->approver->name,
                ] : null;
            }),
        ];
    }
}
