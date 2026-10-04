export class UnauthorizedError extends Error {}
export class ForbiddenError extends Error {}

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

/** The widget's HTTP client for one site. The visitor token is kept in localStorage, per site key. */
export function createClient({ apiUrl, siteKey }) {
  const base = apiUrl.replace(/\/+$/, '')
  const storageKey = `chat-widget:${siteKey}`

  // Storage can throw (blocked third-party storage, private mode): the widget then simply
  // starts as a new visitor on every page load.
  function loadSession() {
    try {
      return JSON.parse(localStorage.getItem(storageKey))
    } catch {
      return null
    }
  }

  function saveSession(session) {
    try {
      localStorage.setItem(storageKey, JSON.stringify(session))
    } catch {
      // ignore
    }
  }

  function clearSession() {
    try {
      localStorage.removeItem(storageKey)
    } catch {
      // ignore
    }
  }

  async function request(method, path, { body, token, query } = {}) {
    const qs = query ? new URLSearchParams(Object.entries(query).filter(([, v]) => v !== undefined && v !== null)).toString() : ''
    const response = await fetch(`${base}${path}${qs ? `?${qs}` : ''}`, {
      method,
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
      },
      body: body ? JSON.stringify(body) : undefined,
    })

    if (response.status === 401) throw new UnauthorizedError()
    if (response.status === 403) throw new ForbiddenError()
    if (response.status === 429) throw new RateLimitError(Number(response.headers.get('Retry-After')) || 60)
    if (response.status === 422) throw new ValidationError((await response.json()).errors ?? {})
    if (!response.ok) throw new Error(`${method} ${path} failed with ${response.status}`)

    return response.json()
  }

  /** Identify this browser as a visitor. The server issues the token. */
  async function startSession() {
    const { data } = await request('POST', '/widget/session', {
      body: { site_key: siteKey, page_url: window.location.href },
    })
    const session = { token: data.token, visitorId: data.visitor_id }
    saveSession(session)
    return session
  }

  return {
    authEndpoint: `${base}/broadcasting/auth`,
    loadSession,
    clearSession,
    startSession,
    fetchConversation: async (token) => (await request('GET', '/widget/conversation', { token })).data,
    /** A window of the visitor's messages: `{ before_seq }` pages back, `{ after_seq }` recovers a gap. */
    fetchMessages: async (token, query) => {
      const res = await request('GET', '/widget/messages', { token, query })
      return { messages: res.data, meta: res.meta }
    },
    // The same client_message_id on every retry makes the send idempotent on the server.
    postMessage: async (token, body, clientMessageId) =>
      (await request('POST', '/widget/messages', { token, body: { body, client_message_id: clientMessageId } })).data,
    /** The visitor has seen the team's messages up to `seq`. */
    markRead: async (token, seq) => (await request('POST', '/widget/read', { token, body: { seq } })).data,
    updateProfile: async (token, profile) => (await request('PATCH', '/widget/visitor', { token, body: profile })).data,
  }
}

/** A UUID v4 for client_message_id; crypto.randomUUID needs a secure context, which a customer's site may lack. */
export function newClientMessageId() {
  if (globalThis.crypto?.randomUUID) return globalThis.crypto.randomUUID()
  const b = globalThis.crypto.getRandomValues(new Uint8Array(16))
  b[6] = (b[6] & 0x0f) | 0x40
  b[8] = (b[8] & 0x3f) | 0x80
  const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('')
  return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`
}
