<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { createEcho } from './echo'
import { ForbiddenError, RateLimitError, UnauthorizedError, ValidationError, createClient, newClientMessageId } from './api'

const props = defineProps({
  siteKey: { type: String, required: true },
  apiUrl: { type: String, required: true },
})

const client = createClient({ apiUrl: props.apiUrl, siteKey: props.siteKey })
const dismissedKey = `chat-widget:${props.siteKey}:profile-dismissed`

// 'loading' | 'ready' | 'forbidden' | 'error'. A forbidden widget (origin not allowed) renders nothing.
const status = ref('loading')
const open = ref(false)
const messages = ref([]) // confirmed by the server, ordered by seq
const outbox = ref([]) // sent from here, not yet confirmed: { client_message_id, body, status: 'sending' | 'failed' }
const hasMoreBefore = ref(false)
const conversationStatus = ref(null) // 'open' | 'pending' | 'closed' | null (no conversation yet)
const teamReadSeq = ref(0) // the team has read our messages up to here ("Seen")
const readSeq = ref(0) // we have read the team's messages up to here
const loadingEarlier = ref(false)
const draft = ref('')
const notice = ref('')
const profile = ref({ name: null, email: null })
const profileForm = ref({ name: '', email: '' })
const profileErrors = ref({})
const profileDismissed = ref(readDismissed())
const messagesEl = ref(null)

let session = null
let echo = null
let conversationId = null

// Confirmed messages, then the ones still on their way.
// Operator messages that arrived while the window was closed or hidden.
const unreadCount = computed(() => messages.value.filter((m) => m.sender_type === 'operator' && m.seq > readSeq.value).length)
// The newest of our own messages the team has seen.
const seenMessageId = computed(() => {
  const seen = messages.value.filter((m) => m.sender_type === 'visitor' && m.seq <= teamReadSeq.value)
  return seen.length ? seen[seen.length - 1].id : null
})
const timeline = computed(() => [...messages.value, ...outbox.value])
const askForProfile = computed(() => open.value && !profileDismissed.value && !profile.value.name && !profile.value.email)

function readDismissed() {
  try {
    return sessionStorage.getItem(dismissedKey) === '1'
  } catch {
    return false
  }
}

function dismissProfile() {
  profileDismissed.value = true
  try {
    sessionStorage.setItem(dismissedKey, '1')
  } catch {
    // ignore
  }
}

async function scrollToEnd() {
  await nextTick()
  if (messagesEl.value) messagesEl.value.scrollTop = messagesEl.value.scrollHeight
}

function lastConfirmedSeq() {
  return messages.value.reduce((max, m) => Math.max(max, m.seq), 0)
}

/** Insert a server message in seq order. The socket, the POST response and gap recovery may all deliver the same one. */
function addMessage(message) {
  if (conversationId && message.conversation_id !== conversationId) {
    // The old conversation was closed and the visitor's next message started a new one.
    messages.value = []
    hasMoreBefore.value = false
    teamReadSeq.value = 0
    readSeq.value = 0
  }
  conversationId = message.conversation_id
  if (message.client_message_id) outbox.value = outbox.value.filter((o) => o.client_message_id !== message.client_message_id)
  if (messages.value.some((m) => m.id === message.id)) return
  const at = messages.value.findIndex((m) => m.seq > message.seq)
  if (at === -1) messages.value.push(message)
  else messages.value.splice(at, 0, message)
}

/** A message pushed over the socket. It may be older than the loaded window, or reveal that we missed some. */
function applyState(state) {
  if (!state || (conversationId && state.id !== conversationId)) return
  conversationStatus.value = state.status
  teamReadSeq.value = Math.max(teamReadSeq.value, state.team_read_seq)
}

/** Tell the server what the visitor has seen, but only while the window is open and the page is visible. */
async function markRead() {
  if (!open.value || document.visibilityState !== 'visible' || !session) return
  const newest = messages.value.reduce((max, m) => (m.sender_type === 'operator' ? Math.max(max, m.seq) : max), 0)
  if (newest <= readSeq.value) return
  readSeq.value = newest
  try {
    await client.markRead(session.token, newest)
  } catch (error) {
    readSeq.value = Math.min(readSeq.value, newest - 1) // try again with the next message
    console.warn('[chat-widget] could not report what was read', error)
  }
}

async function onLive(message, state) {
  const first = messages.value[0]
  const last = lastConfirmedSeq()
  if (conversationId === message.conversation_id && hasMoreBefore.value && first && message.seq < first.seq) {
    return // belongs to the part of history not loaded yet; "Load earlier" will bring it
  }
  if (conversationId === message.conversation_id && last > 0 && message.seq > last + 1) {
    await recoverGap() // numbers are gap-free, so a jump means events were missed
  } else {
    addMessage(message)
  }
  // After addMessage: a message that starts a new conversation resets the old state first.
  applyState(state)
  await scrollToEnd()
  await markRead()
}

/** After a reconnect, fetch whatever was broadcast while the socket was down. */
async function recoverGap() {
  if (!session) return
  try {
    let more = true
    while (more) {
      const { messages: batch, meta } = await client.fetchMessages(session.token, { after_seq: lastConfirmedSeq() })
      batch.forEach(addMessage)
      more = meta.has_more_after && batch.length > 0
    }
    // A close, or a "Seen", may also have been missed while offline.
    const fresh = await client.fetchConversation(session.token)
    if (fresh.conversation_id === conversationId) {
      conversationStatus.value = fresh.status
      teamReadSeq.value = Math.max(teamReadSeq.value, fresh.team_read_seq)
    }
    await scrollToEnd()
    await markRead()
  } catch (error) {
    console.warn('[chat-widget] could not catch up after reconnecting', error)
  }
}

async function loadEarlier() {
  if (loadingEarlier.value || !hasMoreBefore.value) return
  loadingEarlier.value = true
  const el = messagesEl.value
  const previousHeight = el?.scrollHeight ?? 0
  try {
    const { messages: batch, meta } = await client.fetchMessages(session.token, { before_seq: messages.value[0].seq })
    batch.forEach(addMessage)
    hasMoreBefore.value = meta.has_more_before
    await nextTick()
    // Keep what the visitor was reading in place instead of jumping to the top.
    if (el) el.scrollTop = el.scrollHeight - previousHeight
  } catch (error) {
    notice.value = describe(error)
  } finally {
    loadingEarlier.value = false
  }
}

function describe(error) {
  if (error instanceof RateLimitError) return `Too many requests. Please try again in ${error.retryAfter} seconds.`
  return 'Something went wrong. Please try again.'
}

function onFatal(error) {
  if (error instanceof ForbiddenError) {
    console.warn('[chat-widget] This website is not allowed to use this site key.')
    status.value = 'forbidden'
    return
  }
  console.error('[chat-widget]', error)
  status.value = 'error'
  notice.value = describe(error)
}

async function connect() {
  session = client.loadSession() ?? (await client.startSession())

  let conversation
  try {
    conversation = await client.fetchConversation(session.token)
  } catch (error) {
    if (!(error instanceof UnauthorizedError)) throw error
    // The stored token is unknown or has expired: start over as a new visitor.
    client.clearSession()
    session = await client.startSession()
    conversation = await client.fetchConversation(session.token)
  }

  messages.value = conversation.messages
  hasMoreBefore.value = conversation.has_more_before
  conversationId = conversation.conversation_id
  conversationStatus.value = conversation.status
  teamReadSeq.value = conversation.team_read_seq
  readSeq.value = conversation.visitor_read_seq
  profile.value = conversation.visitor

  echo = createEcho({ token: session.token, realtime: conversation.realtime, authEndpoint: client.authEndpoint })
  // The leading dot opts out of Echo's namespace prefix: the event is named by broadcastAs().
  echo.private(`visitor.${session.visitorId}`).listen('.message.sent', ({ message, conversation }) => onLive(message, conversation))
    .listen('.conversation.updated', ({ conversation }) => applyState(conversation))
  // Messages broadcast while the socket was down are lost to it: re-fetch them on every reconnect.
  let wasConnected = false
  echo.connector.pusher.connection.bind('state_change', ({ current }) => {
    if (current !== 'connected') return
    if (wasConnected) recoverGap()
    wasConnected = true
  })

  status.value = 'ready'
}

async function deliver(entry) {
  entry.status = 'sending'
  notice.value = ''
  try {
    // The same client_message_id on a retry: if the first attempt did arrive, the server returns that message.
    const message = await client.postMessage(session.token, entry.body, entry.client_message_id)
    addMessage(message)
    // Writing always leaves the conversation open (a closed one was replaced by a new one).
    conversationStatus.value = 'open'
  } catch (error) {
    if (error instanceof ForbiddenError) return onFatal(error)
    if (error instanceof ValidationError) {
      // Retrying the same text would fail the same way: drop it and give the text back.
      outbox.value = outbox.value.filter((o) => o !== entry)
      draft.value = entry.body
      notice.value = 'That message cannot be sent.'
      return
    }
    entry.status = 'failed'
    notice.value = error instanceof RateLimitError ? describe(error) : ''
  }
  await scrollToEnd()
}

async function submit() {
  const body = draft.value.trim()
  if (!body) return
  draft.value = ''
  const entry = reactive({ client_message_id: newClientMessageId(), body, status: 'sending', sender_type: 'visitor' })
  outbox.value.push(entry)
  await scrollToEnd()
  await deliver(entry)
}

function retry(entry) {
  if (entry.status === 'failed') deliver(entry)
}

function toggle() {
  open.value = !open.value
  if (open.value) scrollToEnd().then(markRead)
}

async function saveProfile() {
  profileErrors.value = {}
  try {
    profile.value = await client.updateProfile(session.token, {
      name: profileForm.value.name.trim() || null,
      email: profileForm.value.email.trim() || null,
    })
    dismissProfile()
  } catch (error) {
    if (error instanceof ValidationError) {
      profileErrors.value = error.errors
    } else if (error instanceof ForbiddenError) {
      onFatal(error)
    } else {
      notice.value = describe(error)
    }
  }
}

onMounted(async () => {
  try {
    await connect()
    await scrollToEnd()
  } catch (error) {
    onFatal(error)
  }
})

document.addEventListener('visibilitychange', markRead)
onBeforeUnmount(() => {
  document.removeEventListener('visibilitychange', markRead)
  echo?.disconnect()
})
</script>

<template>
  <div v-if="status !== 'forbidden'" class="cw">
    <section v-if="open" class="cw-window" aria-label="Chat">
      <header>Chat with us</header>

      <form v-if="askForProfile" class="cw-profile" @submit.prevent="saveProfile">
        <p>Tell us who you are <span>(optional)</span></p>
        <input v-model="profileForm.name" maxlength="50" placeholder="Name" autocomplete="name" dir="auto" />
        <small v-if="profileErrors.name" class="cw-error">{{ profileErrors.name[0] }}</small>
        <input v-model="profileForm.email" type="email" placeholder="Email" autocomplete="email" />
        <small v-if="profileErrors.email" class="cw-error">{{ profileErrors.email[0] }}</small>
        <div class="cw-row">
          <button type="submit">Save</button>
          <button type="button" class="cw-link" @click="dismissProfile">Skip</button>
        </div>
      </form>

      <div ref="messagesEl" class="cw-messages" role="log" aria-live="polite">
        <button v-if="hasMoreBefore" type="button" class="cw-link cw-earlier" :disabled="loadingEarlier" @click="loadEarlier">
          {{ loadingEarlier ? 'Loading…' : 'Load earlier messages' }}
        </button>
        <template v-for="m in timeline" :key="m.id ?? m.client_message_id">
          <div class="cw-bubble" :class="[m.sender_type, { pending: m.status === 'sending', failed: m.status === 'failed' }]" dir="auto">{{ m.body }}</div>
          <div v-if="m.id && m.id === seenMessageId" class="cw-seen">Seen</div>
          <div v-if="m.status === 'failed'" class="cw-failed">
            Not sent · <button type="button" class="cw-link" @click="retry(m)">Retry</button>
          </div>
        </template>
        <p v-if="conversationStatus === 'closed'" class="cw-closed">This conversation was closed by our team. Send a message to start a new one.</p>
      </div>

      <p v-if="notice" class="cw-error cw-notice" role="alert">{{ notice }}</p>

      <form class="cw-composer" @submit.prevent="submit">
        <input v-model="draft" placeholder="Type a message…" autocomplete="off" dir="auto" :disabled="status !== 'ready'" />
        <button type="submit" :disabled="status !== 'ready'">Send</button>
      </form>
    </section>

    <button class="cw-toggle" type="button" :aria-expanded="open" @click="toggle">
      {{ open ? '×' : 'Chat' }}<span v-if="!open && unreadCount" class="cw-badge">{{ unreadCount }}</span>
    </button>
  </div>
</template>

<style>
/* `all: initial` stops the host page's inherited font, color and line-height from reaching the widget. */
:host { all: initial; }
.cw, .cw * { box-sizing: border-box; font-family: system-ui, -apple-system, 'Segoe UI', sans-serif; font-size: 14px; line-height: 1.4; }
.cw { position: fixed; right: 20px; bottom: 20px; z-index: 2147483000; display: flex; flex-direction: column; align-items: flex-end; gap: 10px; color: #1f2937; }
.cw-toggle { padding: 12px 18px; border: 0; border-radius: 24px; background: #4f46e5; color: #fff; cursor: pointer; font-weight: 600; }
.cw-window { width: 320px; height: 440px; max-height: calc(100vh - 90px); display: flex; flex-direction: column; background: #fff; border: 1px solid #ddd; border-radius: 12px; box-shadow: 0 8px 24px rgba(0, 0, 0, 0.15); overflow: hidden; }
.cw-window header { padding: 12px; background: #4f46e5; color: #fff; font-weight: 600; }
.cw-profile { display: flex; flex-direction: column; gap: 6px; padding: 10px; background: #f5f5ff; border-bottom: 1px solid #e5e7eb; }
.cw-profile p { margin: 0; font-weight: 600; }
.cw-profile p span { font-weight: 400; color: #6b7280; }
.cw-row { display: flex; gap: 8px; align-items: center; }
.cw-messages { flex: 1; overflow-y: auto; padding: 10px; display: flex; flex-direction: column; gap: 6px; }
.cw-bubble { max-width: 80%; padding: 8px 12px; border-radius: 12px; background: #f1f1f1; align-self: flex-start; white-space: pre-wrap; overflow-wrap: anywhere; }
.cw-bubble.pending { opacity: 0.6; }
.cw-failed { align-self: flex-end; font-size: 12px; color: #b00020; }
.cw-failed button { padding: 0; }
.cw-seen { align-self: flex-end; font-size: 11px; color: #6b7280; }
.cw-closed { margin: 4px 0 0; padding: 8px; border-radius: 8px; background: #f3f4f6; color: #4b5563; font-size: 13px; text-align: center; }
.cw-badge { margin-left: 8px; padding: 0 7px; border-radius: 10px; background: #dc2626; color: #fff; font-size: 12px; }
.cw-earlier { align-self: center; }
.cw-bubble.visitor { background: #4f46e5; color: #fff; align-self: flex-end; }
.cw-bubble.visitor.failed { background: #b00020; }
.cw-composer { display: flex; gap: 6px; padding: 10px; border-top: 1px solid #eee; }
.cw input { flex: 1; min-width: 0; padding: 8px; border: 1px solid #ccc; border-radius: 6px; background: #fff; color: #1f2937; }
.cw button { padding: 8px 12px; border: 0; border-radius: 6px; background: #4f46e5; color: #fff; cursor: pointer; }
.cw button:disabled { opacity: 0.5; cursor: default; }
.cw .cw-link { background: none; color: #4f46e5; }
.cw-error { color: #b00020; font-size: 13px; }
.cw-notice { margin: 0; padding: 0 10px; }
</style>
