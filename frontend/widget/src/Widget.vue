<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { createEcho } from './echo'
import { UnauthorizedError, clearSession, fetchConversation, loadSession, postMessage, startSession } from './session'

const open = ref(false)
const messages = ref([])
const draft = ref('')
const error = ref('')
const messagesEl = ref(null)

let session = null
let echo = null

async function scrollToEnd() {
  await nextTick()
  if (messagesEl.value) messagesEl.value.scrollTop = messagesEl.value.scrollHeight
}

function appendMessage(message) {
  if (!messages.value.some((m) => m.id === message.id)) messages.value.push(message)
}

async function connect() {
  session = loadSession() ?? (await startSession())

  let conversation
  try {
    conversation = await fetchConversation(session.token)
  } catch (e) {
    if (!(e instanceof UnauthorizedError)) throw e
    // The stored token is no longer known to the server: start over as a new visitor.
    clearSession()
    session = await startSession()
    conversation = await fetchConversation(session.token)
  }

  messages.value = conversation.messages

  echo = createEcho(session.token)
  // The leading dot opts out of Echo's namespace prefix: the event is named by broadcastAs().
  echo.private(`visitor.${session.visitorId}`).listen('.message.sent', async ({ message }) => {
    appendMessage(message)
    await scrollToEnd()
  })
}

async function submit() {
  const body = draft.value.trim()
  if (!body) return
  draft.value = ''
  error.value = ''
  try {
    // The message is added when it comes back (here or over the socket); duplicates are dropped by id.
    appendMessage(await postMessage(session.token, body))
    await scrollToEnd()
  } catch (e) {
    draft.value = body
    error.value = 'Message could not be sent.'
  }
}

onMounted(async () => {
  try {
    await connect()
    await scrollToEnd()
  } catch (e) {
    error.value = 'Chat is unavailable.'
  }
})

onBeforeUnmount(() => echo?.disconnect())
</script>

<template>
  <div class="cw">
    <section v-if="open" class="cw-window">
      <header>Chat with us</header>
      <div ref="messagesEl" class="cw-messages">
        <div v-for="m in messages" :key="m.id" class="cw-bubble" :class="m.sender_type">{{ m.body }}</div>
      </div>
      <p v-if="error" class="cw-error">{{ error }}</p>
      <form @submit.prevent="submit">
        <input v-model="draft" placeholder="Type a message…" autocomplete="off" />
        <button type="submit">Send</button>
      </form>
    </section>
    <button class="cw-toggle" @click="open = !open">{{ open ? '×' : 'Chat' }}</button>
  </div>
</template>

<style>
.cw { position: fixed; right: 20px; bottom: 20px; font-family: system-ui, sans-serif; display: flex; flex-direction: column; align-items: flex-end; gap: 10px; }
.cw-toggle { padding: 12px 18px; border: 0; border-radius: 24px; background: #4f46e5; color: #fff; cursor: pointer; }
.cw-window { width: 320px; height: 420px; display: flex; flex-direction: column; background: #fff; border: 1px solid #ddd; border-radius: 12px; box-shadow: 0 8px 24px rgba(0, 0, 0, 0.15); overflow: hidden; }
.cw-window header { padding: 12px; background: #4f46e5; color: #fff; font-weight: 600; }
.cw-messages { flex: 1; overflow-y: auto; padding: 10px; display: flex; flex-direction: column; gap: 6px; }
.cw-bubble { max-width: 80%; padding: 8px 12px; border-radius: 12px; background: #f1f1f1; align-self: flex-start; white-space: pre-wrap; }
.cw-bubble.visitor { background: #4f46e5; color: #fff; align-self: flex-end; }
.cw-window form { display: flex; gap: 6px; padding: 10px; border-top: 1px solid #eee; }
.cw-window input { flex: 1; padding: 8px; border: 1px solid #ccc; border-radius: 6px; }
.cw-error { margin: 0; padding: 0 10px; color: #b00020; font-size: 13px; }
</style>
