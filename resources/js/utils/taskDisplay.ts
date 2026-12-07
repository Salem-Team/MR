export type TaskClientRef = {
  id?: number | null
  name?: string | null
  company?: string | null
  branch?: { id?: number | null; name?: string | null } | null
} | null | undefined

export type TaskProjectRef = {
  name?: string | null
  client?: TaskClientRef
} | null | undefined

export type TaskListItem = {
  id: number
  name: string
  status: string
  project?: TaskProjectRef
}

const STATUS_COLORS: Record<string, string> = {
  todo: 'info',
  in_progress: 'primary',
  review: 'warning',
  completed: 'success',
  cancelled: 'error',
}

const STATUS_LABELS: Record<string, string> = {
  todo: 'قيد الانتظار',
  in_progress: 'قيد التنفيذ',
  review: 'قيد المراجعة',
  completed: 'مكتمل',
  cancelled: 'ملغي',
}

const PRIORITY_COLORS: Record<string, string> = {
  low: 'success',
  medium: 'info',
  high: 'warning',
  urgent: 'error',
}

const PRIORITY_LABELS: Record<string, string> = {
  low: 'منخفضة',
  medium: 'متوسطة',
  high: 'عالية',
  urgent: 'عاجلة',
}

export function getTaskStatusColor(status: string): string {
  return STATUS_COLORS[status] || 'secondary'
}

export function getTaskStatusLabel(status: string): string {
  return STATUS_LABELS[status] || 'غير محدد'
}

export function getTaskPriorityColor(priority: string): string {
  return PRIORITY_COLORS[priority] || 'secondary'
}

export function getTaskPriorityLabel(priority: string): string {
  return PRIORITY_LABELS[priority] || priority
}

export function getClientDisplayName(client?: TaskClientRef): string | null {
  if (!client)
    return null
  const company = String(client.company || '').trim()
  const name = String(client.name || '').trim()
  if (company && name)
    return `${name} (${company})`
  return company || name || null
}

export function getBranchDisplayName(branch?: { name?: string | null } | null): string | null {
  const name = String(branch?.name || '').trim()
  return name || null
}

export function isTaskCompletable(status: string): boolean {
  return status !== 'completed' && status !== 'cancelled'
}

/** سطور سياق المهمة لرسائل التأكيد (عميل، فرع، ملف). */
export function buildTaskContextLines(task: TaskListItem): string[] {
  const lines: string[] = []
  const client = getClientDisplayName(task.project?.client)
  const branch = getBranchDisplayName(task.project?.client?.branch)
  if (client)
    lines.push(`العميل: ${client}`)
  if (branch)
    lines.push(`الفرع: ${branch}`)
  if (task.project?.name)
    lines.push(`المشروع: ${task.project.name}`)
  return lines
}
