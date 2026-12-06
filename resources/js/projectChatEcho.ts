import Echo from 'laravel-echo'
import Pusher from 'pusher-js'

export interface ProjectChatRoomPayload {
  type: 'sync' | 'deleted'
  message_id?: number | null
  project_id: number
}

function isLocalHostLike(hostname: string): boolean {
  const h = hostname.toLowerCase()
  return h === '' || h === 'localhost' || h === '127.0.0.1' || h === '[::1]'
}

/**
 * يطابق config/broadcasting.php: لا نفتح WebSocket إذا لم يكن BROADCAST_CONNECTION=reverb
 * (حتى لو بقي VITE_REVERB_APP_KEY في الـ build).
 */
function isEchoAllowedByLaravelPage(): boolean {
  if (typeof window === 'undefined')
    return false

  const w = window as Window & { __crmEchoClientEnabled?: boolean }
  if (typeof w.__crmEchoClientEnabled === 'boolean')
    return w.__crmEchoClientEnabled

  return false
}

/**
 * Laravel Reverb + Echo (بروتوكول Pusher).
 * - يُفعّل فقط إذا عرّفت VITE_REVERB_APP_KEY **و** السيرفر يضبط window.__crmEchoClientEnabled (Reverb فعلياً).
 * - إذا وُضعت VITE_REVERB_HOST=localhost عند الـ build ثم نُشر الموقع على دومين حقيقي، تُستبدل
 *   الإعدادات تلقائياً بمضيف الصفحة و TLS حتى لا يبقى المتصفح يحاول ws://localhost:8080 خاطئاً.
 */
export function createProjectChatEcho(): Echo | null {
  const clientOff = String(import.meta.env.VITE_REVERB_CLIENT ?? '').toLowerCase()
  if (['0', 'false', 'off', 'no'].includes(clientOff))
    return null

  const key = import.meta.env.VITE_REVERB_APP_KEY as string | undefined
  if (!key)
    return null

  if (!isEchoAllowedByLaravelPage())
    return null

  const bakedHost = String(import.meta.env.VITE_REVERB_HOST ?? '').trim()
  const bakedScheme = String(import.meta.env.VITE_REVERB_SCHEME ?? '').trim()
  const bakedPortRaw = import.meta.env.VITE_REVERB_PORT

  const useRuntimeHost
    = typeof window !== 'undefined'
    && isLocalHostLike(bakedHost)
    && !isLocalHostLike(window.location.hostname)

  const host = useRuntimeHost
    ? window.location.hostname
    : (bakedHost || window.location.hostname)

  const pageHttps = typeof window !== 'undefined' && window.location.protocol === 'https:'
  const scheme = useRuntimeHost
    ? (pageHttps ? 'https' : (bakedScheme || 'http'))
    : (bakedScheme || 'https')
  const forceTLS = scheme === 'https'

  let port = Number(bakedPortRaw)
  if (!Number.isFinite(port) || port <= 0)
    port = forceTLS ? 443 : 8080

  if (useRuntimeHost && pageHttps && port === 8080)
    port = 443

  window.Pusher = Pusher

  return new Echo({
    broadcaster: 'reverb',
    key,
    wsHost: host,
    wsPort: port,
    wssPort: port,
    forceTLS,
    disableStats: true,
    enabledTransports: forceTLS ? ['wss'] : ['ws', 'wss'],
    authorizer: (channel, _options) => ({
      authorize: (socketId: string, callback: (error: boolean, data?: object) => void) => {
        window.axios
          .post('/broadcasting/auth', {
            socket_id: socketId,
            channel_name: channel.name,
          })
          .then(response => callback(false, response.data))
          .catch(() => callback(true))
      },
    }),
  })
}
