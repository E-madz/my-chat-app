<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { createEcho } from './echo'
import { ForbiddenError, RateLimitError, UnauthorizedError, ValidationError, createClient } from './api'

const props = defineProps({
  siteKey: { type: String, required: true },
  apiUrl: { type: String, required: true },
})

const client = createClient({ apiUrl: props.apiUrl, siteKey: props.siteKey })
const dismissedKey = `chat-widget:${props.siteKey}:profile-dismissed`

// 'loading' | 'ready' | 'forbidden' | 'error'. A forbidden widget (origin not allowed) renders nothing.
const status = ref('loading')
const open = ref(false)
const messages = ref([])
const draft = ref('')
const notice = ref('')
const profile = ref({ name: null, email: null })
const profileForm = ref({ name: '', email: '' })
const profileErrors = ref({})
const profileDismissed = ref(readDismissed())
const messagesEl = ref(null)

let session = null
let echo = null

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

function appendMessage(message) {
  if (!messages.value.some((m) => m.id === message.id)) messages.value.push(message)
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
  profile.value = conversation.visitor

  echo = createEcho({ token: session.token, realtime: conversation.realtime, authEndpoint: client.authEndpoint })
  // The leading dot opts out of Echo's namespace prefix: the event is named by broadcastAs().
  echo.private(`visitor.${session.visitorId}`).listen('.message.sent', async ({ message }) => {
    appendMessage(message)
    await scrollToEnd()
  })

  status.value = 'ready'
}

async function submit() {
  const body = draft.value.trim()
  if (!body) return
  draft.value = ''
  notice.value = ''
  try {
    // Added when it comes back here or over the socket; duplicates are dropped by id.
    appendMessage(await client.postMessage(session.token, body))
    await scrollToEnd()
  } catch (error) {
    draft.value = body
    if (error instanceof ForbiddenError) return onFatal(error)
    notice.value = error instanceof ValidationError ? 'That message cannot be sent.' : describe(error)
  }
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

onBeforeUnmount(() => echo?.disconnect())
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
        <div v-for="m in messages" :key="m.id" class="cw-bubble" :class="m.sender_type" dir="auto">{{ m.body }}</div>
      </div>

      <p v-if="notice" class="cw-error cw-notice" role="alert">{{ notice }}</p>

      <form class="cw-composer" @submit.prevent="submit">
        <input v-model="draft" placeholder="Type a message…" autocomplete="off" dir="auto" :disabled="status !== 'ready'" />
        <button type="submit" :disabled="status !== 'ready'">Send</button>
      </form>
    </section>

    <button class="cw-toggle" type="button" :aria-expanded="open" @click="open = !open">{{ open ? '×' : 'Chat' }}</button>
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
.cw-bubble.visitor { background: #4f46e5; color: #fff; align-self: flex-end; }
.cw-composer { display: flex; gap: 6px; padding: 10px; border-top: 1px solid #eee; }
.cw input { flex: 1; min-width: 0; padding: 8px; border: 1px solid #ccc; border-radius: 6px; background: #fff; color: #1f2937; }
.cw button { padding: 8px 12px; border: 0; border-radius: 6px; background: #4f46e5; color: #fff; cursor: pointer; }
.cw button:disabled { opacity: 0.5; cursor: default; }
.cw .cw-link { background: none; color: #4f46e5; }
.cw-error { color: #b00020; font-size: 13px; }
.cw-notice { margin: 0; padding: 0 10px; }
</style>
