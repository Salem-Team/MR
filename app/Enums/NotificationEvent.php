<?php

namespace App\Enums;

/**
 * System notification events — كل حدث يولد إشعاراً.
 * Use with NotificationService::dispatchEvent() or templates.
 */
enum NotificationEvent: string
{
    // User
    case USER_CREATED = 'user.created';
    case USER_APPROVED = 'user.approved';
    case USER_REJECTED = 'user.rejected';
    case USER_UPDATED = 'user.updated';
    case PASSWORD_CHANGED = 'user.password_changed';
    case ACCOUNT_SUSPENDED = 'user.suspended';

    // Clients
    case CLIENT_CREATED = 'client.created';
    case CLIENT_UPDATED = 'client.updated';

    // Work
    case ORDER_CREATED = 'order.created';
    case ORDER_UPDATED = 'order.updated';
    case PROJECT_CREATED = 'project.created';
    case PROJECT_UPDATED = 'project.updated';
    case TASK_CREATED = 'task.created';
    case TASK_UPDATED = 'task.updated';
    case TASK_ASSIGNED = 'task.assigned';
    case TASK_DEADLINE_APPROACHING = 'task.deadline_approaching';
    case TASK_OVERDUE = 'task.overdue';
    case TASK_DELETED = 'task.deleted';
    case CONTRACT_CREATED = 'contract.created';
    case CONTRACT_SIGNED = 'contract.signed';

    // Finance
    case INVOICE_CREATED = 'invoice.created';
    case INVOICE_OVERDUE = 'invoice.overdue';
    case PAYMENT_RECEIVED = 'payment.received';

    // HR
    case LEAVE_SUBMITTED = 'leave.submitted';
    case LEAVE_APPROVED = 'leave.approved';
    case LEAVE_REJECTED = 'leave.rejected';

    // System
    case SYSTEM_ERROR = 'system.error';
    case SYSTEM_UPDATE = 'system.update';
    case JOB_FAILED = 'system.job_failed';
    case SECURITY_ALERT = 'security.alert';

    // Roles & Permissions
    case ROLE_UPDATED = 'role.updated';
    case PERMISSION_CHANGED = 'permission.changed';

    public function defaultType(): string
    {
        return match ($this) {
            self::USER_REJECTED, self::LEAVE_REJECTED => 'warning',
            self::SYSTEM_ERROR, self::JOB_FAILED, self::SECURITY_ALERT => 'error',
            self::INVOICE_OVERDUE, self::TASK_DEADLINE_APPROACHING, self::TASK_OVERDUE, self::TASK_DELETED => 'warning',
            self::USER_APPROVED, self::LEAVE_APPROVED, self::PAYMENT_RECEIVED, self::CONTRACT_SIGNED => 'success',
            self::SYSTEM_UPDATE => 'info',
            default => 'activity',
        };
    }

    public function defaultPriority(): string
    {
        return match ($this) {
            self::SYSTEM_ERROR, self::SECURITY_ALERT, self::JOB_FAILED => 'critical',
            self::INVOICE_OVERDUE, self::ACCOUNT_SUSPENDED, self::TASK_DEADLINE_APPROACHING, self::TASK_OVERDUE => 'high',
            self::USER_APPROVED, self::USER_REJECTED, self::LEAVE_APPROVED, self::LEAVE_REJECTED => 'high',
            default => 'normal',
        };
    }
}
