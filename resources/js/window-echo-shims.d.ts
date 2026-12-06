import type PusherDefault from 'pusher-js'

declare global {
  interface Window {
    Pusher: typeof PusherDefault
    /** من app.blade.php — يطابق BROADCAST_CONNECTION=reverb + مفتاح Reverb */
    __crmEchoClientEnabled?: boolean
  }
}

export {}
