const API_URL = import.meta.env.VITE_API_URL
const SITE_KEY = import.meta.env.VITE_SITE_KEY
const STORAGE_KEY = `chat-widget:${SITE_KEY}`

export class UnauthorizedError extends Error {}

export function loadSession() {
  try {
    return JSON.parse(localStorage.getItem(STORAGE_KEY))
  } catch {
    return null
  }
}

export function clearSession() {
  localStorage.removeItem(STORAGE_KEY)
}

async function request(method, path, { body, token } = {}) {
  const response = await fetch(`${API_URL}${path}`, {
    method,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
    body: body ? JSON.stringify(body) : undefined,
  })

  if (response.status === 401) throw new UnauthorizedError()
  if (!response.ok) throw new Error(`${method} ${path} failed with ${response.status}`)

  return (await response.json()).data
}

/** Identify this browser as a visitor. The server issues the token; it is kept in localStorage. */
export async function startSession() {
  const data = await request('POST', '/widget/session', { body: { site_key: SITE_KEY } })
  const session = { token: data.token, visitorId: data.visitor_id }
  localStorage.setItem(STORAGE_KEY, JSON.stringify(session))
  return session
}

export const fetchConversation = (token) => request('GET', '/widget/conversation', { token })
export const postMessage = (token, body) => request('POST', '/widget/messages', { token, body: { body } })
