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

  async function request(method, path, { body, token } = {}) {
    const response = await fetch(`${base}${path}`, {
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

    return (await response.json()).data
  }

  /** Identify this browser as a visitor. The server issues the token. */
  async function startSession() {
    const data = await request('POST', '/widget/session', {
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
    fetchConversation: (token) => request('GET', '/widget/conversation', { token }),
    postMessage: (token, body) => request('POST', '/widget/messages', { token, body: { body } }),
    updateProfile: (token, profile) => request('PATCH', '/widget/visitor', { token, body: profile }),
  }
}
