/** مسار صفحة الملف (Show) لآخر محادثة فُتحت — للوصول السريع من الشريط السفلي؛ لا يُرسل للخادم. */
export const CRM_LAST_PROJECT_CHAT_PATH_KEY = 'crm_last_project_chat_path'

const PATH_RE = /^\/work\/projects\/\d+$/

export function readLastProjectChatPath(): string | null {
  if (typeof window === 'undefined')
    return null
  try {
    const v = sessionStorage.getItem(CRM_LAST_PROJECT_CHAT_PATH_KEY)
    if (!v || !PATH_RE.test(v))
      return null
    return v
  }
  catch {
    return null
  }
}

export function rememberProjectChatPath(projectId: number): void {
  if (typeof window === 'undefined')
    return
  try {
    const id = Math.floor(Number(projectId))
    if (!Number.isFinite(id) || id <= 0)
      return
    sessionStorage.setItem(CRM_LAST_PROJECT_CHAT_PATH_KEY, `/work/projects/${id}`)
  }
  catch {
    //
  }
}
