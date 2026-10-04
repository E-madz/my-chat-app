import { auth, clearSession, setSession } from './auth'

const API_URL = import.meta.env.VITE_API_URL

export class UnauthorizedError extends Error {}

export class RateLimitError extends Error {
  constructor(retryAfter) {
    super('Too many requests')
    this.retryAfter = retryAfter
  }
}

export class ValidationError extends Error {
  constructor(errors) {
    super('Validation failed')
    this.errors = errors
  }
}

async function request(method, path, { body, authenticated = true } = {}) {
  const response = await fetch(`${API_URL}${path}`, {
    method,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      ...(authenticated && auth.token ? { Authorization: `Bearer ${auth.token}` } : {}),
    },
    body: body ? JSON.stringify(body) : undefined,
  })

  // An authenticated 401 means the token was revoked or expired: sign out everywhere in the app.
  if (response.status === 401 && authenticated) {
    clearSession()
    throw new UnauthorizedError()
  }
  if (response.status === 429) throw new RateLimitError(Number(response.headers.get('Retry-After')) || 60)
  if (response.status === 422) throw new ValidationError((await response.json()).errors ?? {})
  if (!response.ok) throw new Error(`${method} ${path} failed with ${response.status}`)

  return response.status === 204 ? null : (await response.json()).data
}

export async function login(email, password) {
  setSession(await request('POST', '/auth/login', { body: { email, password, device_name: 'Operator panel' }, authenticated: false }))
}

export async function logout() {
  try {
    await request('POST', '/auth/logout')
  } catch {
    // already signed out or unreachable: the local session ends either way
  } finally {
    clearSession()
  }
}

export const changePassword = (current, next, confirmation) =>
  request('PUT', '/auth/password', { body: { current_password: current, password: next, password_confirmation: confirmation } })

export const getMe = () => request('GET', '/auth/me')
export const listConversations = () => request('GET', '/panel/conversations')
export const listMessages = (conversationId) => request('GET', `/panel/conversations/${conversationId}/messages`)
export const sendReply = (conversationId, text) =>
  request('POST', `/panel/conversations/${conversationId}/messages`, { body: { body: text } })
