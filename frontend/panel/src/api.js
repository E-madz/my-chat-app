import { auth, clearSession, setSession } from './auth'

const API_URL = import.meta.env.VITE_API_URL

export class UnauthorizedError extends Error {}
export class ForbiddenError extends Error {}
export class NotFoundError extends Error {}

/** The server refused because of the current state (e.g. deleting a site that has conversations). */
export class ConflictError extends Error {}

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

async function messageOf(response, fallback) {
  try {
    return (await response.json()).message || fallback
  } catch {
    return fallback
  }
}

async function request(method, path, { body, authenticated = true, query, envelope = false } = {}) {
  const qs = query ? new URLSearchParams(Object.entries(query).filter(([, v]) => v !== undefined && v !== null)).toString() : ''
  const response = await fetch(`${API_URL}${path}${qs ? `?${qs}` : ''}`, {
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
  if (response.status === 403) throw new ForbiddenError(await messageOf(response, 'You do not have permission to do that.'))
  if (response.status === 404) throw new NotFoundError('Not found. It may have been removed.')
  if (response.status === 409) throw new ConflictError(await messageOf(response, 'That conflicts with the current state.'))
  if (response.status === 429) throw new RateLimitError(Number(response.headers.get('Retry-After')) || 60)
  if (response.status === 422) throw new ValidationError((await response.json()).errors ?? {})
  if (!response.ok) throw new Error(`${method} ${path} failed with ${response.status}`)

  if (response.status === 204) return null
  const json = await response.json()
  return envelope ? json : json.data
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
/** `status`: 'active' (open + pending), 'open', 'pending' or 'closed'; omitted lists everything. */
export const listConversations = (status) => request('GET', '/panel/conversations', { query: { status } })
export const closeConversation = (id) => request('POST', `/panel/conversations/${id}/close`)
export const reopenConversation = (id) => request('POST', `/panel/conversations/${id}/reopen`)
/** The team has read the visitor's messages up to `seq`. */
export const markConversationRead = (id, seq) => request('POST', `/panel/conversations/${id}/read`, { body: { seq } })
/** A window of messages: `{ before_seq }` pages back, `{ after_seq }` recovers a gap. Resolves `{ data, meta }`. */
export const listMessages = (conversationId, query) =>
  request('GET', `/panel/conversations/${conversationId}/messages`, { query, envelope: true })
// The same client_message_id on every retry makes the send idempotent on the server.
export const sendReply = (conversationId, text, clientMessageId) =>
  request('POST', `/panel/conversations/${conversationId}/messages`, { body: { body: text, client_message_id: clientMessageId } })

/** A UUID v4 for client_message_id; crypto.randomUUID needs a secure context. */
export function newClientMessageId() {
  if (globalThis.crypto?.randomUUID) return globalThis.crypto.randomUUID()
  const b = globalThis.crypto.getRandomValues(new Uint8Array(16))
  b[6] = (b[6] & 0x0f) | 0x40
  b[8] = (b[8] & 0x3f) | 0x80
  const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('')
  return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`
}

export const listMembers = () => request('GET', '/panel/members')
export const createMember = (member) => request('POST', '/panel/members', { body: member })
export const updateMember = (id, changes) => request('PATCH', `/panel/members/${id}`, { body: changes })
export const deleteMember = (id) => request('DELETE', `/panel/members/${id}`)

export const listSites = () => request('GET', '/panel/sites')
export const createSite = (site) => request('POST', '/panel/sites', { body: site })
export const updateSite = (id, changes) => request('PATCH', `/panel/sites/${id}`, { body: changes })
export const deleteSite = (id) => request('DELETE', `/panel/sites/${id}`)
