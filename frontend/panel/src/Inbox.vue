<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { auth } from './auth'
import { connectEcho, disconnectEcho } from './echo'
import { UnauthorizedError, getMe, listConversations, listMessages, sendReply } from './api'

const conversations = ref([])
const selectedId = ref(null)
const messages = ref([])
const draft = ref('')
const error = ref('')
const messagesEl = ref(null)

const selected = computed(() => conversations.value.find((c) => c.id === selectedId.value))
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
  conversations.value = (await listConversations()).sort(byActivity)
}

async function select(id) {
  selectedId.value = id
  messages.value = await listMessages(id)
  await scrollToEnd()
}

async function scrollToEnd() {
  await nextTick()
  if (messagesEl.value) messagesEl.value.scrollTop = messagesEl.value.scrollHeight
}

function appendMessage(message) {
  if (!messages.value.some((m) => m.id === message.id)) messages.value.push(message)
}

async function onMessageSent({ message }) {
  const known = conversations.value.find((c) => c.id === message.conversation_id)

  if (!known) {
    await loadConversations()
  } else {
    known.last_message_at = message.created_at
    known.latest_message = message
    conversations.value.sort(byActivity)
  }

  if (message.conversation_id === selectedId.value) {
    appendMessage(message)
    await scrollToEnd()
  }
}

function onVisitorUpdated({ visitor }) {
  // The visitor's name/email changed in the widget: refresh every conversation of theirs, live.
  for (const conversation of conversations.value) {
    if (conversation.visitor?.id === visitor.id) conversation.visitor = visitor
  }
}

async function submit() {
  const body = draft.value.trim()
  if (!body || !selectedId.value) return
  draft.value = ''
  error.value = ''
  try {
    // The reply is added when it comes back over the socket (deduplicated by id).
    appendMessage(await sendReply(selectedId.value, body))
    await scrollToEnd()
  } catch (e) {
    if (e instanceof UnauthorizedError) return // signed out: the login screen replaces this view
    draft.value = body
    error.value = e.message
  }
}

onMounted(async () => {
  try {
    // Refresh who we are (the role may have changed since the token was issued).
    const me = await getMe()
    auth.member = me

    // The leading dot opts out of Echo's namespace prefix: the event is named by broadcastAs().
    connectEcho(auth.token)
      .private(`workspace.${me.workspace_id}`)
      .listen('.message.sent', onMessageSent)
      .listen('.visitor.updated', onVisitorUpdated)
    await loadConversations()
  } catch (e) {
    if (e instanceof UnauthorizedError) return
    error.value = e.message
  }
})

// Signing out unmounts this view; drop the socket so a stale token cannot keep listening.
onBeforeUnmount(disconnectEcho)
</script>

<template>
  <main class="panel">
    <aside class="list">
      <h1>Conversations</h1>
      <p v-if="!conversations.length" class="muted">No conversations yet.</p>
      <button
        v-for="c in conversations"
        :key="c.id"
        class="item"
        :class="{ active: c.id === selectedId }"
        @click="select(c.id)"
      >
        <span class="item-head">
          <strong>{{ visitorName(c.visitor) }}</strong>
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
          <span v-if="selected.visitor.email">{{ selected.visitor.email }}</span>
          <dl>
            <dt>Site</dt><dd>{{ selected.site?.name ?? '—' }}</dd>
            <dt>IP</dt><dd>{{ selected.visitor.ip_address ?? '—' }}</dd>
            <dt>Browser</dt><dd :title="selected.visitor.user_agent">{{ selected.visitor.user_agent ?? '—' }}</dd>
            <dt>Page</dt><dd :title="selected.visitor.initial_url">{{ selected.visitor.initial_url ?? '—' }}</dd>
            <dt>Last seen</dt><dd>{{ formatDate(selected.visitor.last_seen_at) || '—' }}</dd>
          </dl>
        </header>
        <div ref="messagesEl" class="messages">
          <div v-for="m in messages" :key="m.id" class="bubble-wrap" :class="m.sender_type">
            <small v-if="m.sender_type === 'operator'" class="sender" :class="{ removed: m.sender?.removed }">{{ senderLabel(m) }}</small>
            <div class="bubble" :class="m.sender_type" dir="auto">{{ m.body }}</div>
          </div>
        </div>
        <form class="composer" @submit.prevent="submit">
          <input v-model="draft" placeholder="Write a reply…" autocomplete="off" dir="auto" />
          <button type="submit">Send</button>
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
.composer { display: flex; gap: 8px; padding-top: 12px; }
.composer input { flex: 1; padding: 10px; border: 1px solid #ccc; border-radius: 6px; }
.composer button { padding: 10px 16px; }
.error { color: #b00020; }
</style>
