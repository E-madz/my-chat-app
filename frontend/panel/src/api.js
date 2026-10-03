const API_URL = import.meta.env.VITE_API_URL
const TOKEN = import.meta.env.VITE_PANEL_TOKEN

async function request(method, path, body) {
  const response = await fetch(`${API_URL}${path}`, {
    method,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      Authorization: `Bearer ${TOKEN}`,
    },
    body: body ? JSON.stringify(body) : undefined,
  })

  if (!response.ok) {
    throw new Error(`${method} ${path} failed with ${response.status}`)
  }

  return (await response.json()).data
}

export const getMe = () => request('GET', '/panel/me')
export const listConversations = () => request('GET', '/panel/conversations')
export const listMessages = (conversationId) => request('GET', `/panel/conversations/${conversationId}/messages`)
export const sendReply = (conversationId, body) => request('POST', `/panel/conversations/${conversationId}/messages`, { body })
