/** قائمة المكلفين كما يعرضها AssigneePicker: الأساسي أولاً ثم المساعدون. */
export function assigneeIds(primary?: number | null, helpers?: number[] | null): number[] {
  return primary ? [primary, ...(helpers ?? [])] : []
}

export function assigneePayload(ids: number[]) {
  return { assigned_to: ids[0] ?? null, helper_ids: ids.slice(1) }
}
