import { router } from '@inertiajs/vue3'
import { readCsrfMetaContent, readXsrfTokenFromCookie } from '@/utils/xsrfHeaders'

/**
 * CSRF-safe logout (POST only). Prefer this over GET /logout.
 */
export function secureLogout(): void {
  try {
    router.post('/logout')
    return
  }
  catch {
    // Fall through to form POST when Inertia router is unavailable.
  }

  if (typeof document === 'undefined')
    return

  const form = document.createElement('form')
  form.method = 'POST'
  form.action = '/logout'
  form.style.display = 'none'

  const token = readCsrfMetaContent() || readXsrfTokenFromCookie()
  if (token) {
    const input = document.createElement('input')
    input.type = 'hidden'
    input.name = '_token'
    input.value = token
    form.appendChild(input)
  }

  document.body.appendChild(form)
  form.submit()
}
