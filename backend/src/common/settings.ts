import { context } from './context';

/** From config/module_settings.php. */
const DEFAULTS: Record<string, unknown> = {
  'crm.default_currency': 'EGP', 'crm.client_stage': 'booking', 'crm.unique_phone': false, 'crm.require_loss_reason': false, 'crm.allow_reopen_lost': true, 'crm.allow_leave_done': false,
  'boq.default_admin_pct': 10, 'boq.default_vat_pct': 14, 'projects.progress_in_progress': 50, 'projects.progress_review': 75, 'projects.task_prefix': 'TSK-', 'projects.project_prefix': 'PRJ-', 'projects.non_overdue_statuses': ['completed', 'cancelled'],
  'inventory.allow_negative_stock': false, 'inventory.low_stock_threshold': null, 'accounting.fiscal_year_start_month': 1,
  'accounting.decimal_places': 2, 'estimation.price_quote_prefix': 'PSQ-', 'estimation.default_tax_rate': 0, 'estimation.tax_mode': 'document',
  'accounting.invoice_prefix': 'INV-', 'accounting.payment_prefix': 'PAY-', 'accounting.expense_prefix': 'EXP-', 'tax_invoice.start_number': 1, 'tax_invoice.vat_rate': 15, 'tax_invoice.retention_percent': 0, 'tax_invoice.currency': 'SAR',
  'hr.weekend_days': ['fri', 'sat'], 'hr.attendance_edit_days': 7, 'hr.leave_past_days': 7, 'hr.salary_day_divisor': 30, 'hr.basic_hour_rate': null, 'hr.late_grace_minutes': 0,
  'inspection_card.bullets': 'انتقالات المهندسين من الشركه لموقع الوحده\nمناقشه العميل من خلال المهندس في الموقع الخاص به\nرفع مقاسات\nرسم بلان 2D بتوضيح اماكن الفرش بالمقاسات والتعديل المعماري\nمناقشه حضرتك داخل الشركه مع المهندس محمد رفعت\nالمقايسه الي بيتم ارسالها لحضرتك بعد المناقشه',
  'inspection_card.engineer_name': 'م. سيد رفعت', 'inspection_card.engineer_phone': '', 'inspection_card.delivery_text': 'من 15 إلى 20 يوم', 'inspection_card.delivery_note': 'من معد المعاينة',
};

/** One module setting, read from the table each time so that a change made in Laravel counts at once. */
export async function setting(key: string): Promise<unknown> {
  const row = await context().db.module_settings.findUnique({ where: { key }, select: { value: true } });
  return row ? row.value : DEFAULTS[key];
}
