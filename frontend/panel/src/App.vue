<script setup>
import { computed, onMounted, watch } from 'vue'
import { auth, isAuthenticated } from './auth'
import { UnauthorizedError, getMe } from './api'
import { go, view } from './nav'
import { canManageSites } from './permissions'
import Inbox from './Inbox.vue'
import Login from './Login.vue'
import Sites from './Sites.vue'
import Team from './Team.vue'
import TopBar from './TopBar.vue'

// A page the member may not open (e.g. Sites for an operator) falls back to the inbox.
const page = computed(() => (view.value === 'sites' && auth.member && !canManageSites(auth.member) ? 'inbox' : view.value))

/** Re-read who we are on every page change: the role may have changed, or the token been revoked. */
async function refreshMe() {
  if (!isAuthenticated.value) return
  try {
    auth.member = await getMe()
  } catch (e) {
    if (!(e instanceof UnauthorizedError)) console.error(e)
  }
}

onMounted(refreshMe)
watch(view, refreshMe)
// Keep the address honest: when the page shown differs from the one asked for (an operator opening
// #/sites), correct the hash. Watching both matters: `page` alone does not change in that case.
watch([view, page], ([asked, shown]) => {
  if (asked !== shown) go(shown)
}, { immediate: true })
</script>

<template>
  <Login v-if="!isAuthenticated" />
  <div v-else class="shell">
    <TopBar />
    <Inbox v-if="page === 'inbox'" />
    <Team v-else-if="page === 'team'" />
    <Sites v-else-if="page === 'sites'" />
  </div>
</template>

<style>
body { margin: 0; font-family: system-ui, sans-serif; }
.error { color: #b00020; font-size: 13px; margin: 0; }
.muted { color: #777; font-size: 13px; }
.shell { display: flex; flex-direction: column; height: 100vh; }
</style>
