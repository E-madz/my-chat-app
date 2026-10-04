<script setup>
import { ref } from 'vue'
import { RateLimitError, ValidationError, changePassword } from './api'

const emit = defineEmits(['close'])

const current = ref('')
const next = ref('')
const confirmation = ref('')
const errors = ref({})
const message = ref('')
const done = ref(false)
const busy = ref(false)

async function submit() {
  errors.value = {}
  message.value = ''
  busy.value = true
  try {
    await changePassword(current.value, next.value, confirmation.value)
    done.value = true
    message.value = 'Password changed. Your other sessions were signed out.'
  } catch (e) {
    if (e instanceof ValidationError) errors.value = e.errors
    else if (e instanceof RateLimitError) message.value = `Too many attempts. Try again in ${e.retryAfter} seconds.`
    else message.value = 'Could not change the password.'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="overlay" @click.self="emit('close')">
    <form class="dialog" @submit.prevent="submit">
      <h2>Change password</h2>
      <template v-if="!done">
        <label>Current password <input v-model="current" type="password" autocomplete="current-password" required /></label>
        <small v-if="errors.current_password" class="error">{{ errors.current_password[0] }}</small>
        <label>New password <input v-model="next" type="password" autocomplete="new-password" required /></label>
        <small v-if="errors.password" class="error">{{ errors.password[0] }}</small>
        <label>Repeat new password <input v-model="confirmation" type="password" autocomplete="new-password" required /></label>
      </template>
      <p v-if="message" :class="done ? 'ok' : 'error'" role="status">{{ message }}</p>
      <div class="row">
        <button v-if="!done" type="submit" :disabled="busy">Change password</button>
        <button type="button" class="secondary" @click="emit('close')">{{ done ? 'Close' : 'Cancel' }}</button>
      </div>
    </form>
  </div>
</template>

<style>
.overlay { position: fixed; inset: 0; display: grid; place-items: center; background: rgba(0, 0, 0, 0.35); z-index: 10; }
.dialog { width: 340px; display: flex; flex-direction: column; gap: 10px; padding: 20px; background: #fff; border-radius: 12px; }
.dialog h2 { margin: 0 0 4px; font-size: 18px; }
.dialog label { display: flex; flex-direction: column; gap: 4px; font-size: 13px; color: #555; }
.dialog input { padding: 8px; border: 1px solid #ccc; border-radius: 6px; font-size: 14px; }
.dialog .row { display: flex; gap: 8px; }
.dialog button { padding: 8px 14px; border: 0; border-radius: 6px; background: #4f46e5; color: #fff; cursor: pointer; }
.dialog button.secondary { background: #eee; color: #333; }
.ok { color: #0a7a3d; }
</style>
