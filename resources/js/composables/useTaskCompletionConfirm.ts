import { useDialog } from '@/composables/useDialog'
import {
  buildTaskContextLines,
  type TaskListItem,
} from '@/utils/taskDisplay'

/**
 * تأكيد إكمال المهام — نمط موحّد على مستوى النظام (قائمة، تفاصيل، كانبان).
 */
export function useTaskCompletionConfirm() {
  const { showConfirm, showAlert } = useDialog()

  function formatTaskConfirmMessage(task: TaskListItem, action: 'complete' | 'reopen'): string {
    const context = buildTaskContextLines(task)
    const intro = action === 'complete'
      ? `هل تريد إكمال المهمة «${task.name}»؟`
      : `هل تريد إعادة فتح المهمة «${task.name}»؟`
    if (!context.length)
      return intro
    return `${intro}\n\n${context.join('\n')}`
  }

  async function confirmCompleteTask(task: TaskListItem): Promise<boolean> {
    return showConfirm({
      title: 'تأكيد إكمال المهمة',
      message: formatTaskConfirmMessage(task, 'complete'),
      confirmText: 'إكمال',
      cancelText: 'إلغاء',
      variant: 'success',
    })
  }

  async function confirmReopenTask(task: TaskListItem): Promise<boolean> {
    return showConfirm({
      title: 'تأكيد إعادة الفتح',
      message: formatTaskConfirmMessage(task, 'reopen'),
      confirmText: 'إعادة فتح',
      cancelText: 'إلغاء',
      variant: 'warning',
    })
  }

  async function confirmCompleteAllTasks(count: number, hasActiveFilters: boolean): Promise<boolean> {
    if (count <= 0) {
      showAlert('لا توجد مهام قابلة للإكمال ضمن التصفية الحالية.', 'info')
      return false
    }

    const scope = hasActiveFilters
      ? 'ضمن نتائج التصفية الحالية'
      : 'في النظام'

    return showConfirm({
      title: 'تأكيد إكمال الكل',
      message: `سيتم إكمال ${count} ${count === 1 ? 'مهمة' : 'مهمة'} ${scope}.\n\nالمهام المكتملة والملغاة لن تتأثر.`,
      confirmText: 'إكمال الكل',
      cancelText: 'إلغاء',
      variant: 'success',
    })
  }

  async function confirmKanbanComplete(task: TaskListItem): Promise<boolean> {
    return confirmCompleteTask(task)
  }

  return {
    confirmCompleteTask,
    confirmReopenTask,
    confirmCompleteAllTasks,
    confirmKanbanComplete,
  }
}
