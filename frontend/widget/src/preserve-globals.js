// pusher-js assigns `window.Pusher` as a side effect of being imported. A widget embedded in
// someone else's page must leave their globals alone, so this module records the original value
// before pusher-js loads (ES modules evaluate in import order) and embed.js restores it afterwards.
// The widget does not need the global: Echo is handed the Pusher class directly.

const hadPusher = 'Pusher' in window
const originalPusher = window.Pusher

export function restoreGlobals() {
  if (hadPusher) {
    window.Pusher = originalPusher
  } else {
    delete window.Pusher
  }
}
