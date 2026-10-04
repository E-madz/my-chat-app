import { reactive, computed } from 'vue'

const STORAGE_KEY = 'panel-auth'

// The signed-in operator. The token lives in localStorage so a reload keeps the session; it expires
// server-side and is revoked on logout. Any 401 clears it (see api.js).
export const auth = reactive({ token: null, expiresAt: null, member: null })

export const isAuthenticated = computed(() => auth.token !== null)

let expiryTimer = null

function read() {
  try {
    const stored = JSON.parse(localStorage.getItem(STORAGE_KEY))
    if (stored?.token && new Date(stored.expiresAt) > new Date()) return stored
  } catch {
    // unreadable or blocked storage: start signed out
  }
  return null
}

function scheduleExpiry() {
  clearTimeout(expiryTimer)
  if (!auth.expiresAt) return
  // setTimeout cannot exceed ~24.8 days; tokens last 7, but stay safe if that ever grows.
  const wait = Math.min(new Date(auth.expiresAt) - new Date(), 2 ** 31 - 1)
  expiryTimer = setTimeout(clearSession, Math.max(wait, 0))
}

export function setSession({ token, expires_at: expiresAt, member }) {
  Object.assign(auth, { token, expiresAt, member })
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify({ token, expiresAt, member }))
  } catch {
    // the session then lasts until the page is closed
  }
  scheduleExpiry()
}

export function clearSession() {
  clearTimeout(expiryTimer)
  Object.assign(auth, { token: null, expiresAt: null, member: null })
  try {
    localStorage.removeItem(STORAGE_KEY)
  } catch {
    // ignore
  }
}

const stored = read()
if (stored) {
  Object.assign(auth, stored)
  scheduleExpiry()
}
