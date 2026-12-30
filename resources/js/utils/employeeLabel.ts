/** اسم الموظف بالكود في قوائم الاختيار: «الاسم (الكود)». */
export function employeeLabel(e: { name: string; employee_code?: string | null }) {
  return e.employee_code ? `${e.name} (${e.employee_code})` : e.name
}
