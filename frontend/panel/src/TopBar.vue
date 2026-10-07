<script setup>
import { computed, ref } from 'vue'
import { auth } from './auth'
import { logout } from './api'
import { go, view } from './nav'
import { canManageSites } from './permissions'
import ChangePassword from './ChangePassword.vue'

const changingPassword = ref(false)
const tabs = computed(() => [
  { name: 'inbox', label: 'Conversations' },
  { name: 'team', label: 'Team' },
  ...(auth.member && canManageSites(auth.member) ? [{ name: 'sites', label: 'Sites' }] : []),
])
</script>

<template>
  <header class="topbar">
    <strong>Operator panel</strong>
    <nav class="tabs" aria-label="Sections">
      <button
        v-for="tab in tabs"
        :key="tab.name"
        type="button"
        class="tab"
        :class="{ active: view === tab.name }"
        :aria-current="view === tab.name ? 'page' : undefined"
        @click="go(tab.name)"
      >
        {{ tab.label }}
      </button>
    </nav>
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
.tabs { display: flex; gap: 4px; margin-left: 12px; }
.tab { border: 0; background: none; padding: 6px 12px; border-radius: 6px; font-size: 14px; color: #444; cursor: pointer; }
.tab:hover { background: #f3f4f6; }
.tab.active { background: #eef2ff; color: #4338ca; font-weight: 600; }
.role { margin-left: 6px; padding: 2px 8px; border-radius: 10px; background: #eef2ff; color: #4338ca; font-size: 12px; text-transform: capitalize; }
.role.owner { background: #fef3c7; color: #92400e; }
.role.admin { background: #dbeafe; color: #1e40af; }
.link { border: 0; background: none; color: #4f46e5; cursor: pointer; font-size: 14px; padding: 0; }
.link:hover { text-decoration: underline; }
</style>
