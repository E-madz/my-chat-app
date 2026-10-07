<script setup>
import { ref } from 'vue'
import { ForbiddenError, ValidationError, updateMember } from './api'

const props = defineProps({ member: { type: Object, required: true } })
const emit = defineEmits(['close'])

const password = ref('')
const error = ref('')
const done = ref(false)
const busy = ref(false)

async function submit() {
  error.value = ''
  busy.value = true
  try {
    await updateMember(props.member.id, { password: password.value })
    done.value = true
  } catch (e) {
    if (e instanceof ValidationError) error.value = e.errors.password?.[0] ?? 'That password is not acceptable.'
    else if (e instanceof ForbiddenError) error.value = e.message
    else error.value = 'Could not set the password.'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="overlay" @click.self="emit('close')">
    <form class="dialog" @submit.prevent="submit">
      <h2>Set a new password for {{ member.name }}</h2>
      <template v-if="!done">
        <p class="hint">Tell them the new password yourself. They are signed out everywhere and can change it after signing in.</p>
        <label>New password <input v-model="password" type="text" autocomplete="off" required /></label>
        <small v-if="error" class="error">{{ error }}</small>
      </template>
      <p v-else class="ok" role="status">Password set. {{ member.name }} was signed out of all sessions.</p>
      <div class="row">
        <button v-if="!done" type="submit" :disabled="busy">Set password</button>
        <button type="button" class="secondary" @click="emit('close')">{{ done ? 'Close' : 'Cancel' }}</button>
      </div>
    </form>
  </div>
</template>

<style>
.dialog .hint { margin: 0; font-size: 13px; color: #666; }
</style>
