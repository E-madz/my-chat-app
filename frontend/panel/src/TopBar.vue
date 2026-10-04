<script setup>
import { ref } from 'vue'
import { auth } from './auth'
import { logout } from './api'
import ChangePassword from './ChangePassword.vue'

const changingPassword = ref(false)
</script>

<template>
  <header class="topbar">
    <strong>Operator panel</strong>
    <span class="spacer" />
    <span class="who">
      {{ auth.member?.name }}
      <span class="role" :class="auth.member?.role">{{ auth.member?.role }}</span>
    </span>
    <button type="button" class="link" @click="changingPassword = true">Change password</button>
    <button type="button" class="link" @click="logout">Log out</button>
  </header>
  <ChangePassword v-if="changingPassword" @close="changingPassword = false" />
</template>

<style>
.topbar { display: flex; align-items: center; gap: 14px; height: 48px; padding: 0 16px; border-bottom: 1px solid #ddd; background: #fff; }
.topbar .spacer { flex: 1; }
.topbar .who { font-size: 14px; }
.role { margin-left: 6px; padding: 2px 8px; border-radius: 10px; background: #eef2ff; color: #4338ca; font-size: 12px; text-transform: capitalize; }
.role.owner { background: #fef3c7; color: #92400e; }
.role.admin { background: #dbeafe; color: #1e40af; }
.link { border: 0; background: none; color: #4f46e5; cursor: pointer; font-size: 14px; padding: 0; }
.link:hover { text-decoration: underline; }
</style>
