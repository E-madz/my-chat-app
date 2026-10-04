<script setup>
import { isAuthenticated } from './auth'
import Inbox from './Inbox.vue'
import Login from './Login.vue'
import TopBar from './TopBar.vue'
</script>

<template>
  <Login v-if="!isAuthenticated" />
  <div v-else class="shell">
    <TopBar />
    <Inbox />
  </div>
</template>

<style>
body { margin: 0; font-family: system-ui, sans-serif; }
.error { color: #b00020; font-size: 13px; margin: 0; }
.shell { display: flex; flex-direction: column; height: 100vh; }
</style>
