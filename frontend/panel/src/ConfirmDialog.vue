<script setup>
defineProps({
  title: { type: String, required: true },
  message: { type: String, required: true },
  confirmLabel: { type: String, default: 'Confirm' },
  danger: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
})

const emit = defineEmits(['confirm', 'cancel'])
</script>

<template>
  <div class="overlay" @click.self="emit('cancel')">
    <div class="dialog" role="alertdialog" :aria-label="title">
      <h2>{{ title }}</h2>
      <p>{{ message }}</p>
      <div class="row">
        <button type="button" :class="{ danger }" :disabled="busy" @click="emit('confirm')">{{ confirmLabel }}</button>
        <button type="button" class="secondary" @click="emit('cancel')">Cancel</button>
      </div>
    </div>
  </div>
</template>

<style>
.dialog button.danger { background: #b00020; }
</style>
