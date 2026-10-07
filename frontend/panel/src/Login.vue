<script setup>
import { ref } from 'vue'
import { RateLimitError, ValidationError, login } from './api'

const email = ref('')
const password = ref('')
const error = ref('')
const busy = ref(false)

async function submit() {
  error.value = ''
  busy.value = true
  try {
    await login(email.value.trim(), password.value)
  } catch (e) {
    password.value = ''
    if (e instanceof RateLimitError) {
      error.value = `Too many attempts. Try again in ${e.retryAfter} seconds.`
    } else if (e instanceof ValidationError) {
      // One message for "no such email" and "wrong password" alike, as the server does.
      error.value = 'Email or password is incorrect.'
    } else {
      error.value = 'Could not sign in. Please try again.'
    }
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <main class="login">
    <form @submit.prevent="submit">
      <h1>Operator panel</h1>
      <label>Email <input v-model="email" type="email" autocomplete="username" required autofocus /></label>
      <label>Password <input v-model="password" type="password" autocomplete="current-password" required /></label>
      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <button type="submit" :disabled="busy">{{ busy ? 'Signing in…' : 'Sign in' }}</button>
    </form>
  </main>
</template>

<style>
.login { min-height: 100vh; display: grid; place-items: center; background: #f5f5ff; }
.login form { width: 320px; display: flex; flex-direction: column; gap: 12px; padding: 24px; background: #fff; border: 1px solid #ddd; border-radius: 12px; box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08); }
.login h1 { margin: 0 0 4px; font-size: 20px; }
.login label { display: flex; flex-direction: column; gap: 4px; font-size: 13px; color: #555; }
.login input { padding: 10px; border: 1px solid #ccc; border-radius: 6px; font-size: 14px; }
.login button { padding: 10px; border: 0; border-radius: 6px; background: #4f46e5; color: #fff; cursor: pointer; font-size: 14px; }
.login button:disabled { opacity: 0.6; cursor: default; }
</style>
