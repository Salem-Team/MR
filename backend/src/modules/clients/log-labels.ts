/** What the log calls each action: App\\Models\\ClientActivity::LABELS. */
export const LOG_LABELS: Record<string, string> = {
  client_created: 'إنشاء عميل', client_portal_created: 'حساب دخول للعميل', client_updated: 'تحديث بيانات', client_deleted: 'حذف عميل', document_uploaded: 'رفع مستند', document_reviewed: 'رد العميل على التصميم',
  document_deleted: 'حذف مستند', contract_created: 'إنشاء عقد', contract_updated: 'تحديث عقد', contract_deleted: 'حذف عقد', task_created: 'إنشاء مهمة', task_updated: 'تحديث مهمة',
  task_deleted: 'حذف مهمة', project_created: 'إنشاء مشروع', project_updated: 'تحديث مشروع', project_deleted: 'حذف مشروع', invoice_created: 'إنشاء فاتورة', invoice_updated: 'تحديث فاتورة',
  invoice_deleted: 'حذف فاتورة', ticket_created: 'إنشاء تذكرة', custody_created: 'إنشاء عهدة', custody_updated: 'تحديث عهدة', client_file_created: 'ملف عميل', client_file_updated: 'تحديث ملف عميل',
  call: 'مكالمة', follow_up: 'متابعة', meeting: 'اجتماع', follow_up_changed: 'موعد المتابعة', journey_updated: 'رحلة العميل', workflow_updated: 'رحلة العميل',
  workflow_closed: 'رحلة العميل', stage_note: 'ملاحظة على الرحلة', transferred_to_sales: 'تحويل للمبيعات', note: 'ملاحظة', supply_order_created: 'طلب أمر توريد', supply_order_ordered: 'بدء شراء أمر التوريد',
  supply_order_received: 'استلام أمر التوريد', supply_order_cancelled: 'إلغاء أمر التوريد', contract_emailed: 'إرسال العقد بالبريد', contract_signed: 'توقيع العقد', price_quote_sent: 'إرسال عرض السعر', payment_received: 'استلام دفعة',
};
