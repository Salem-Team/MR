export interface StageRole { value: string; title: string; department: string | null }

/** أدوار القسم المختار (أو الأدوار بلا قسم)، ومعها الدور المحفوظ للمرحلة. */
export const rolesFor = (roles: StageRole[], department: string | null, saved?: string | null) =>
  roles.filter(r => r.department === (department || null) || r.value === saved)

/** تغيير القسم يلغي دوراً لا يتبعه، والقسم ذو الدور الواحد يُختار دوره تلقائياً. */
export const roleAfterDepartment = (roles: StageRole[], department: string | null, current: string | null) => {
  const allowed = rolesFor(roles, department)

  return allowed.find(r => r.value === current)?.value ?? (allowed.length === 1 ? allowed[0].value : null)
}
