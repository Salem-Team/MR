/**
 * Session-authenticated task JSON endpoints (Inertia app).
 * Source of truth: `routes/web.php` → `Route::prefix('api/tasks/{task}')`.
 * Not the Sanctum REST `/api/v1/tasks` resource.
 */
export function workTaskBasePath(taskId: number): string {
  return `/api/tasks/${taskId}`
}

export function workTaskAttachmentsCollectionUrl(taskId: number): string {
  return `${workTaskBasePath(taskId)}/attachments`
}

export function workTaskAttachmentToggleCompletionUrl(taskId: number, attachmentId: number): string {
  return `${workTaskBasePath(taskId)}/attachments/${attachmentId}/toggle-completion`
}

export function workTaskCommentsUrl(taskId: number): string {
  return `${workTaskBasePath(taskId)}/comments`
}

export function workTaskSubtasksUrl(taskId: number): string {
  return `${workTaskBasePath(taskId)}/subtasks`
}

export function workTaskToggleCompletionUrl(taskId: number): string {
  return `${workTaskBasePath(taskId)}/toggle-completion`
}

export function workTaskSubtaskToggleUrl(taskId: number, subtaskId: number): string {
  return `${workTaskBasePath(taskId)}/subtasks/${subtaskId}/toggle`
}

export function workTaskSubtaskAttachmentsUrl(taskId: number, subtaskId: number): string {
  return `${workTaskBasePath(taskId)}/subtasks/${subtaskId}/attachments`
}
