export const PROJECT_STATUSES: Record<string, string> = { planning: 'قيد التخطيط', in_progress: 'قيد التنفيذ', on_hold: 'متوقف', completed: 'مكتمل', cancelled: 'ملغي' };
export const TASK_STATUSES: Record<string, string> = { todo: 'قيد الانتظار', in_progress: 'قيد التنفيذ', review: 'قيد المراجعة', completed: 'مكتمل', cancelled: 'ملغي' };
export const CONTRACT_STATUSES: Record<string, string> = { draft: 'مسودة', active: 'نشط', completed: 'مكتمل', cancelled: 'ملغي', expired: 'منتهي' };
/** No longer worked on. */
export const CLOSED = ['completed', 'cancelled'];
