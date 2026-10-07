<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { auth } from './auth'
import { connectEcho, disconnectEcho } from './echo'
import { ConflictError, ForbiddenError, NotFoundError, UnauthorizedError, ValidationError, closeConversation, getMe, listConversations, listMessages, markConversationRead, newClientMessageId, reopenConversation, sendReply } from './api'

const tab = ref('active') // 'active' (open + pending) | 'closed'
const conversations = ref([])
const selectedId = ref(null)
const snapshot = ref(null) // the open conversation, kept even after it leaves the current tab (e.g. just closed)
const messages = ref([]) // confirmed by the server, ordered by seq
const outbox = ref([]) // replies not yet confirmed: { conversation_id, client_message_id, body, status: 'sending' | 'failed' }
const hasMoreBefore = ref(false)
const loadingEarlier = ref(false)
const draft = ref('')
const error = ref('')
const messagesEl = ref(null)

const timeline = computed(() => [...messages.value, ...outbox.value.filter((o) => o.conversation_id === selectedId.value)])
const selected = computed(() => conversations.value.find((c) => c.id === selectedId.value) ?? snapshot.value)
const isClosed = computed(() => selected.value?.status === 'closed')
// The newest operator message the visitor has seen: it gets the "Seen" mark.
const seenMessageId = computed(() => {
  const readSeq = selected.value?.visitor_read_seq ?? 0
  const seen = messages.value.filter((m) => m.sender_type === 'operator' && m.seq <= readSeq)
  return seen.length ? seen[seen.length - 1].id : null
})
const visitorName = (visitor) => visitor?.name ?? `Visitor #${visitor?.id}`
// Who wrote an operator message. A removed member's name is kept, marked as removed.
const senderLabel = (message) => {
  const sender = message.sender
  if (!sender) return ''
  return sender.removed ? `${sender.name ?? 'Former member'} (removed)` : sender.name
}
const formatDate = (iso) => (iso ? new Date(iso).toLocaleString() : '')

const byActivity = (a, b) => (b.last_message_at ?? '').localeCompare(a.last_message_at ?? '')

async function loadConversations() {
  conversations.value = (await listConversations(tab.value)).sort(byActivity)
}

async function switchTab(next) {
  if (tab.value === next) return
  tab.value = next
  error.value = ''
  await loadConversations()
}

async function select(conversation) {
  const id = conversation.id
  selectedId.value = id
  snapshot.value = conversation
  messages.value = []
  hasMoreBefore.value = false
  const page = await listMessages(id)
  if (selectedId.value !== id) return // another conversation was picked meanwhile
  messages.value = page.data
  hasMoreBefore.value = page.meta.has_more_before
  await scrollToEnd()
  await markRead()
}

const belongsToTab = (status) => (tab.value === 'closed' ? status === 'closed' : status !== 'closed')

/** Merge a conversation's new state (status, unread count, read cursors...) into everything that shows it. */
async function applyState(state) {
  const known = conversations.value.find((c) => c.id === state.id)

  if (known) {
    Object.assign(known, state)
    if (!belongsToTab(state.status)) conversations.value = conversations.value.filter((c) => c.id !== state.id)
  } else if (belongsToTab(state.status)) {
    await loadConversations()
  }

  if (snapshot.value?.id === state.id) Object.assign(snapshot.value, state)
  conversations.value.sort(byActivity)
}

/** Tell the server the team has read what is on screen (only while this tab is actually visible). */
async function markRead() {
  const conversation = selected.value
  if (!conversation || document.visibilityState !== 'visible') return
  const newest = messages.value.reduce((max, m) => Math.max(max, m.seq), 0)
  if (newest <= conversation.team_read_seq) return
  try {
    await applyState(await markConversationRead(conversation.id, newest))
  } catch (e) {
    if (!(e instanceof UnauthorizedError)) console.warn('could not mark as read', e)
  }
}

async function changeStatus(action) {
  const conversation = selected.value
  if (!conversation) return
  error.value = ''
  try {
    await applyState(await action(conversation.id))
  } catch (e) {
    if (!(e instanceof UnauthorizedError)) error.value = e.message
  }
}
const close = () => changeStatus(closeConversation)
const reopen = () => changeStatus(reopenConversation)

async function loadEarlier() {
  if (loadingEarlier.value || !hasMoreBefore.value) return
  const id = selectedId.value
  loadingEarlier.value = true
  const el = messagesEl.value
  const previousHeight = el?.scrollHeight ?? 0
  try {
    const page = await listMessages(id, { before_seq: messages.value[0].seq })
    if (selectedId.value !== id) return
    page.data.forEach(addMessage)
    hasMoreBefore.value = page.meta.has_more_before
    await nextTick()
    // Keep what the operator was reading in place instead of jumping to the top.
    if (el) el.scrollTop = el.scrollHeight - previousHeight
  } catch (e) {
    if (!(e instanceof UnauthorizedError)) error.value = e.message
  } finally {
    loadingEarlier.value = false
  }
}

/** After a reconnect, fetch what was broadcast while the socket was down. */
async function recoverGap() {
  try {
    await loadConversations()
    const id = selectedId.value
    if (!id) return
    let more = true
    while (more && selectedId.value === id) {
      const afterSeq = messages.value.reduce((max, m) => Math.max(max, m.seq), 0)
      const page = await listMessages(id, { after_seq: afterSeq })
      page.data.forEach(addMessage)
      more = page.meta.has_more_after && page.data.length > 0
    }
    await scrollToEnd()
    await markRead()
  } catch (e) {
    if (!(e instanceof UnauthorizedError)) console.warn('could not catch up after reconnecting', e)
  }
}

async function scrollToEnd() {
  await nextTick()
  if (messagesEl.value) messagesEl.value.scrollTop = messagesEl.value.scrollHeight
}

/** Insert a server message in seq order. The socket, the POST response and gap recovery may all deliver the same one. */
function addMessage(message) {
  if (message.client_message_id) outbox.value = outbox.value.filter((o) => o.client_message_id !== message.client_message_id)
  if (messages.value.some((m) => m.id === message.id)) return
  const at = messages.value.findIndex((m) => m.seq > message.seq)
  if (at === -1) messages.value.push(message)
  else messages.value.splice(at, 0, message)
}

async function onMessageSent({ message, conversation }) {
  // The event carries the conversation's new state: one event updates the chat and the list.
  const known = conversations.value.find((c) => c.id === message.conversation_id)
  if (known) known.latest_message = message
  await applyState(conversation)

  if (message.conversation_id === selectedId.value) {
    const first = messages.value[0]
    const last = messages.value.reduce((max, m) => Math.max(max, m.seq), 0)
    if (hasMoreBefore.value && first && message.seq < first.seq) return // part of history not loaded yet
    if (last > 0 && message.seq > last + 1) await recoverGap() // numbers are gap-free: a jump means missed events
    else addMessage(message)
    await scrollToEnd()
    if (message.sender_type === 'visitor') await markRead()
  }
}

function onConversationUpdated({ conversation }) {
  return applyState(conversation)
}

function onVisitorUpdated({ visitor }) {
  // The visitor's name/email changed in the widget: refresh every conversation of theirs, live.
  for (const conversation of conversations.value) {
    if (conversation.visitor?.id === visitor.id) conversation.visitor = visitor
  }
}

async function deliver(entry) {
  entry.status = 'sending'
  error.value = ''
  try {
    const message = await sendReply(entry.conversation_id, entry.body, entry.client_message_id)
    // Dropped from the outbox either way; shown only if still looking at that conversation.
    if (message.conversation_id === selectedId.value) addMessage(message)
    else outbox.value = outbox.value.filter((o) => o !== entry)
  } catch (e) {
    if (e instanceof UnauthorizedError) return // signed out: the login screen replaces this view
    if (e instanceof ValidationError || e instanceof ForbiddenError || e instanceof NotFoundError || e instanceof ConflictError) {
      // Retrying would fail the same way: drop it and give the text back.
      outbox.value = outbox.value.filter((o) => o !== entry)
      if (entry.conversation_id === selectedId.value) draft.value = entry.body
      error.value = e instanceof ValidationError ? 'That message cannot be sent.' : e.message
      return
    }
    entry.status = 'failed'
  }
  await scrollToEnd()
}

async function submit() {
  const body = draft.value.trim()
  if (!body || !selectedId.value) return
  draft.value = ''
  const entry = reactive({ conversation_id: selectedId.value, client_message_id: newClientMessageId(), body, status: 'sending', sender_type: 'operator' })
  outbox.value.push(entry)
  await scrollToEnd()
  await deliver(entry)
}

function retry(entry) {
  if (entry.status === 'failed') deliver(entry)
}

onMounted(async () => {
  try {
    // Refresh who we are (the role may have changed since the token was issued).
    const me = await getMe()
    auth.member = me

    // The leading dot opts out of Echo's namespace prefix: the event is named by broadcastAs().
    const echo = connectEcho(auth.token)
    echo
      .private(`workspace.${me.workspace_id}`)
      .listen('.message.sent', onMessageSent)
      .listen('.conversation.updated', onConversationUpdated)
      .listen('.visitor.updated', onVisitorUpdated)
    // Events broadcast while the socket was down are lost to it: re-fetch them on every reconnect.
    let wasConnected = false
    echo.connector.pusher.connection.bind('state_change', ({ current }) => {
      if (current !== 'connected') return
      if (wasConnected) recoverGap()
      wasConnected = true
    })
    await loadConversations()
  } catch (e) {
    if (e instanceof UnauthorizedError) return
    error.value = e.message
  }
})

// Signing out unmounts this view; drop the socket so a stale token cannot keep listening.
const onVisible = () => markRead()
onMounted(() => document.addEventListener('visibilitychange', onVisible))
onBeforeUnmount(() => document.removeEventListener('visibilitychange', onVisible))
onBeforeUnmount(disconnectEcho)
</script>

<template>
  <main class="panel">
    <aside class="list">
      <h1>Conversations</h1>
      <div class="inbox-tabs" role="tablist">
        <button type="button" role="tab" :aria-selected="tab === 'active'" :class="{ on: tab === 'active' }" @click="switchTab('active')">Active</button>
        <button type="button" role="tab" :aria-selected="tab === 'closed'" :class="{ on: tab === 'closed' }" @click="switchTab('closed')">Closed</button>
      </div>
      <p v-if="!conversations.length" class="muted">{{ tab === 'closed' ? 'No closed conversations.' : 'No conversations yet.' }}</p>
      <button
        v-for="c in conversations"
        :key="c.id"
        class="item"
        :class="{ active: c.id === selectedId }"
        @click="select(c)"
      >
        <span class="item-head">
          <strong>{{ visitorName(c.visitor) }}</strong>
          <span v-if="c.unread_count > 0" class="unread" :title="`${c.unread_count} unread`">{{ c.unread_count }}</span>
          <span class="status" :class="c.status">{{ c.status }}</span>
          <span v-if="c.site" class="site-tag" :title="`Website: ${c.site.name}`">{{ c.site.name }}</span>
        </span>
        <span class="muted" dir="auto">{{ c.latest_message?.body }}</span>
      </button>
    </aside>

    <section class="chat">
      <p v-if="!selectedId" class="muted">Select a conversation.</p>
      <template v-else>
        <header v-if="selected" class="visitor">
          <strong>{{ visitorName(selected.visitor) }}</strong>
          <span class="status" :class="selected.status">{{ selected.status }}</span>
          <span v-if="selected.visitor.email">{{ selected.visitor.email }}</span>
          <button v-if="!isClosed" type="button" class="state-btn" @click="close">Close conversation</button>
          <button v-else type="button" class="state-btn" @click="reopen">Reopen</button>
          <dl>
            <dt>Site</dt><dd>{{ selected.site?.name ?? '—' }}</dd>
            <dt>IP</dt><dd>{{ selected.visitor.ip_address ?? '—' }}</dd>
            <dt>Browser</dt><dd :title="selected.visitor.user_agent">{{ selected.visitor.user_agent ?? '—' }}</dd>
            <dt>Page</dt><dd :title="selected.visitor.initial_url">{{ selected.visitor.initial_url ?? '—' }}</dd>
            <dt>Last seen</dt><dd>{{ formatDate(selected.visitor.last_seen_at) || '—' }}</dd>
          </dl>
        </header>
        <div ref="messagesEl" class="messages">
          <button v-if="hasMoreBefore" type="button" class="earlier" :disabled="loadingEarlier" @click="loadEarlier">
            {{ loadingEarlier ? 'Loading…' : 'Load earlier messages' }}
          </button>
          <div v-for="m in timeline" :key="m.id ?? m.client_message_id" class="bubble-wrap" :class="m.sender_type">
            <small v-if="m.sender_type === 'operator' && m.id" class="sender" :class="{ removed: m.sender?.removed }">{{ senderLabel(m) }}</small>
            <div class="bubble" :class="[m.sender_type, { pending: m.status === 'sending', failed: m.status === 'failed' }]" dir="auto">{{ m.body }}</div>
            <small v-if="m.id && m.id === seenMessageId" class="seen">Seen</small>
            <small v-if="m.status === 'failed'" class="failed-note">Not sent · <button type="button" class="link" @click="retry(m)">Retry</button></small>
          </div>
        </div>
        <p v-if="isClosed" class="closed-note">This conversation is closed. Reopen it to reply; if the visitor writes again, a new conversation starts.</p>
        <form class="composer" @submit.prevent="submit">
          <input v-model="draft" placeholder="Write a reply…" autocomplete="off" dir="auto" :disabled="isClosed" />
          <button type="submit" :disabled="isClosed">Send</button>
        </form>
      </template>
      <p v-if="error" class="error">{{ error }}</p>
    </section>
  </main>
</template>

<style>
.panel { display: grid; grid-template-columns: 320px 1fr; flex: 1; min-height: 0; }
.list { border-right: 1px solid #ddd; overflow-y: auto; padding: 12px; }
.list h1 { font-size: 18px; margin: 0 0 12px; }
.item { display: flex; flex-direction: column; width: 100%; text-align: left; gap: 2px; padding: 10px; border: 0; background: none; border-radius: 6px; cursor: pointer; }
.item.active, .item:hover { background: #eef2ff; }
.muted { color: #777; font-size: 13px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.visitor { border-bottom: 1px solid #eee; padding-bottom: 8px; margin-bottom: 8px; font-size: 13px; }
.visitor span { margin-left: 8px; color: #555; }
.visitor dl { display: grid; grid-template-columns: max-content 1fr; gap: 2px 10px; margin: 6px 0 0; }
.visitor dt { color: #777; }
.visitor dd { margin: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.chat { display: flex; flex-direction: column; padding: 12px; min-height: 0; }
.messages { flex: 1; overflow-y: auto; display: flex; flex-direction: column; gap: 6px; }
.item-head { display: flex; align-items: center; gap: 8px; }
.site-tag { max-width: 120px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; padding: 1px 8px; border-radius: 10px; background: #e0f2fe; color: #075985; font-size: 11px; }
.bubble-wrap { display: flex; flex-direction: column; gap: 2px; max-width: 70%; align-self: flex-start; }
.bubble-wrap.operator { align-self: flex-end; align-items: flex-end; }
.sender { color: #777; font-size: 11px; }
.sender.removed { font-style: italic; }
.bubble-wrap .bubble { max-width: 100%; align-self: auto; }
.bubble { max-width: 70%; padding: 8px 12px; border-radius: 12px; background: #f1f1f1; align-self: flex-start; white-space: pre-wrap; overflow-wrap: anywhere; }
.bubble.operator { background: #4f46e5; color: #fff; align-self: flex-end; }
.inbox-tabs { display: flex; gap: 4px; margin-bottom: 8px; }
.inbox-tabs button { padding: 4px 12px; border: 1px solid #ddd; border-radius: 14px; background: #fff; cursor: pointer; }
.inbox-tabs button.on { background: #4f46e5; border-color: #4f46e5; color: #fff; }
.unread { min-width: 18px; padding: 0 6px; border-radius: 9px; background: #dc2626; color: #fff; font-size: 11px; font-weight: 600; text-align: center; }
.status { padding: 1px 8px; border-radius: 10px; font-size: 11px; background: #dcfce7; color: #166534; }
.status.pending { background: #fef9c3; color: #854d0e; }
.status.closed { background: #e5e7eb; color: #374151; }
.state-btn { margin-left: 12px; padding: 3px 10px; cursor: pointer; }
.seen { color: #6b7280; font-size: 11px; }
.closed-note { margin: 8px 0 0; color: #6b7280; font-size: 13px; }
.earlier { align-self: center; padding: 4px 10px; }
.bubble.pending { opacity: 0.6; }
.bubble.operator.failed { background: #b00020; }
.failed-note { color: #b00020; font-size: 12px; }
.link { padding: 0; border: 0; background: none; color: #4f46e5; cursor: pointer; text-decoration: underline; }
.composer { display: flex; gap: 8px; padding-top: 12px; }
.composer input { flex: 1; padding: 10px; border: 1px solid #ccc; border-radius: 6px; }
.composer button { padding: 10px 16px; }
.error { color: #b00020; }
</style>
