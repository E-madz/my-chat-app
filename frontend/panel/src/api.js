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
  if (response.status === 403) throw new ForbiddenError(await messageOf(response, 'You do not have permission to do that.'))
  if (response.status === 404) throw new NotFoundError('Not found. It may have been removed.')
  if (response.status === 409) throw new ConflictError(await messageOf(response, 'That conflicts with the current state.'))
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

export const listMembers = () => request('GET', '/panel/members')
export const createMember = (member) => request('POST', '/panel/members', { body: member })
export const updateMember = (id, changes) => request('PATCH', `/panel/members/${id}`, { body: changes })
export const deleteMember = (id) => request('DELETE', `/panel/members/${id}`)

export const listSites = () => request('GET', '/panel/sites')
export const createSite = (site) => request('POST', '/panel/sites', { body: site })
export const updateSite = (id, changes) => request('PATCH', `/panel/sites/${id}`, { body: changes })
export const deleteSite = (id) => request('DELETE', `/panel/sites/${id}`)
