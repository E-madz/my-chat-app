import Echo from 'laravel-echo'
import Pusher from 'pusher-js'

/**
 * Private channels are authorized by the API (POST /broadcasting/auth) with the visitor's token.
 * Pusher is passed in rather than put on `window`: the widget must not touch the customer's globals.
 */
export function createEcho({ token, realtime, authEndpoint }) {
  return new Echo({
    broadcaster: 'reverb',
    Pusher,
    key: realtime.key,
    wsHost: realtime.host,
    wsPort: realtime.port,
    wssPort: realtime.port,
    forceTLS: realtime.scheme === 'https',
    enabledTransports: ['ws', 'wss'],
    authEndpoint,
    auth: { headers: { Authorization: `Bearer ${token}` } },
  })
}
