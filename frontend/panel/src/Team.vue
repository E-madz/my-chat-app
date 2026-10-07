<script setup>
import { computed, onMounted, ref } from 'vue'
import { auth } from './auth'
import { ForbiddenError, NotFoundError, UnauthorizedError, ValidationError, createMember, deleteMember, listMembers, updateMember } from './api'
import { assignableRoles, canChangeRole, canCreateMembers, canRemove, canRename, canSetPassword } from './permissions'
import ConfirmDialog from './ConfirmDialog.vue'
import SetPasswordDialog from './SetPasswordDialog.vue'

const members = ref([])
const loading = ref(true)
const notice = ref('')
const error = ref('')

const me = computed(() => auth.member)
const roles = computed(() => assignableRoles(me.value))
const sorted = computed(() => [...members.value].sort((a, b) => rank(b.role) - rank(a.role) || a.name.localeCompare(b.name)))
const rank = (role) => ({ owner: 3, admin: 2, operator: 1 })[role] ?? 0

// ---- add --------------------------------------------------------------------------------------
const adding = ref(false)
const form = ref(emptyForm())
const formErrors = ref({})
const saving = ref(false)

function emptyForm() {
  return { name: '', email: '', role: 'operator', password: '' }
}

function openAdd() {
  form.value = { ...emptyForm(), role: roles.value.at(-1) }
  formErrors.value = {}
  adding.value = true
}

async function add() {
  formErrors.value = {}
  saving.value = true
  try {
    members.value.push(await createMember(form.value))
    notice.value = `${form.value.name} was added. Give them the password you set; they can change it after signing in.`
    adding.value = false
  } catch (e) {
    if (e instanceof ValidationError) formErrors.value = e.errors
    else report(e)
  } finally {
    saving.value = false
  }
}

// ---- edit -------------------------------------------------------------------------------------
const renaming = ref(null) // { id, name }
const settingPasswordFor = ref(null)
const removing = ref(null)

function startRename(member) {
  renaming.value = { id: member.id, name: member.name, error: '' }
}

async function saveRename() {
  const { id, name } = renaming.value
  try {
    replace(await updateMember(id, { name }))
    renaming.value = null
    notice.value = 'Name updated.'
  } catch (e) {
    if (e instanceof ValidationError) renaming.value.error = e.errors.name?.[0] ?? 'Invalid name.'
    else report(e)
  }
}

async function changeRole(member, role) {
  try {
    replace(await updateMember(member.id, { role }))
    notice.value = `${member.name} is now ${role === 'admin' ? 'an admin' : 'an operator'}.`
  } catch (e) {
    report(e)
    await load() // put the select back to what the server says
  }
}

async function confirmRemove() {
  const member = removing.value
  try {
    await deleteMember(member.id)
    members.value = members.value.filter((m) => m.id !== member.id)
    notice.value = `${member.name} was removed and signed out.`
  } catch (e) {
    report(e)
  } finally {
    removing.value = null
  }
}

// ---- plumbing ---------------------------------------------------------------------------------
function replace(updated) {
  members.value = members.value.map((m) => (m.id === updated.id ? updated : m))
}

function report(e) {
  if (e instanceof UnauthorizedError) return // the login screen replaces this page
  if (e instanceof ForbiddenError || e instanceof NotFoundError) error.value = e.message
  else error.value = 'Something went wrong. Please try again.'
}

async function load() {
  try {
    members.value = await listMembers()
  } catch (e) {
    report(e)
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <section class="page">
    <header class="page-head">
      <h1>Team</h1>
      <button v-if="canCreateMembers(me)" type="button" @click="openAdd">Add member</button>
    </header>

    <p v-if="notice" class="notice" role="status">{{ notice }}</p>
    <p v-if="error" class="error" role="alert">{{ error }}</p>

    <form v-if="adding" class="card form" @submit.prevent="add">
      <h2>Add a member</h2>
      <label>Name <input v-model="form.name" maxlength="50" required /></label>
      <small v-if="formErrors.name" class="error">{{ formErrors.name[0] }}</small>
      <label>Email <input v-model="form.email" type="email" required /></label>
      <small v-if="formErrors.email" class="error">{{ formErrors.email[0] }}</small>
      <label>
        Role
        <select v-model="form.role">
          <option v-for="role in roles" :key="role" :value="role">{{ role }}</option>
        </select>
      </label>
      <small v-if="formErrors.role" class="error">{{ formErrors.role[0] }}</small>
      <label>Initial password <input v-model="form.password" type="text" autocomplete="off" required /></label>
      <small class="hint">You choose it and tell them. At least 10 characters.</small>
      <small v-if="formErrors.password" class="error">{{ formErrors.password[0] }}</small>
      <div class="row">
        <button type="submit" :disabled="saving">Add member</button>
        <button type="button" class="secondary" @click="adding = false">Cancel</button>
      </div>
    </form>

    <p v-if="loading" class="muted">Loading…</p>
    <table v-else class="table">
      <thead>
        <tr><th>Name</th><th>Email</th><th>Role</th><th class="actions-col">Actions</th></tr>
      </thead>
      <tbody>
        <tr v-for="m in sorted" :key="m.id" :data-member="m.email">
          <td>
            <form v-if="renaming?.id === m.id" class="inline" @submit.prevent="saveRename">
              <input v-model="renaming.name" maxlength="50" required autofocus aria-label="Name" />
              <button type="submit">Save</button>
              <button type="button" class="secondary" @click="renaming = null">Cancel</button>
              <small v-if="renaming.error" class="error">{{ renaming.error }}</small>
            </form>
            <template v-else>
              {{ m.name }} <span v-if="m.id === me.id" class="muted">(you)</span>
            </template>
          </td>
          <td>{{ m.email }}</td>
          <td>
            <select
              v-if="canChangeRole(me, m)"
              :value="m.role"
              :aria-label="`Role of ${m.name}`"
              @change="changeRole(m, $event.target.value)"
            >
              <option v-for="role in ['admin', 'operator']" :key="role" :value="role">{{ role }}</option>
            </select>
            <span v-else class="role" :class="m.role">{{ m.role }}</span>
          </td>
          <td class="actions-col">
            <button v-if="canRename(me, m) && renaming?.id !== m.id" type="button" class="link" @click="startRename(m)">Rename</button>
            <button v-if="canSetPassword(me, m)" type="button" class="link" @click="settingPasswordFor = m">Set password</button>
            <button v-if="canRemove(me, m)" type="button" class="link danger-link" @click="removing = m">Remove</button>
          </td>
        </tr>
      </tbody>
    </table>

    <SetPasswordDialog v-if="settingPasswordFor" :member="settingPasswordFor" @close="settingPasswordFor = null" />
    <ConfirmDialog
      v-if="removing"
      title="Remove member"
      :message="`Remove ${removing.name} (${removing.email})? They are signed out immediately. Their past messages stay in the conversations.`"
      confirm-label="Remove"
      danger
      @confirm="confirmRemove"
      @cancel="removing = null"
    />
  </section>
</template>

<style>
.page { flex: 1; min-height: 0; overflow-y: auto; padding: 20px 28px; }
.page-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; }
.page-head h1 { margin: 0; font-size: 22px; }
.page button, .page select { font-size: 14px; }
.page .page-head button, .page .form button[type='submit'], .page .inline button[type='submit'] { padding: 8px 14px; border: 0; border-radius: 6px; background: #4f46e5; color: #fff; cursor: pointer; }
.page button.secondary { padding: 8px 14px; border: 0; border-radius: 6px; background: #eee; color: #333; cursor: pointer; }
.page button:disabled { opacity: 0.6; cursor: default; }
.card { border: 1px solid #ddd; border-radius: 10px; padding: 16px; background: #fff; margin-bottom: 14px; }
.card h2 { margin: 0 0 10px; font-size: 16px; }
.form { display: flex; flex-direction: column; gap: 8px; max-width: 420px; }
.form label { display: flex; flex-direction: column; gap: 4px; font-size: 13px; color: #555; }
.form input, .form select, .form textarea { padding: 8px; border: 1px solid #ccc; border-radius: 6px; font-size: 14px; font-family: inherit; }
.form .row, .inline { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.hint { color: #666; font-size: 12px; }
.notice { margin: 0 0 12px; padding: 8px 12px; background: #ecfdf5; color: #065f46; border-radius: 6px; font-size: 14px; }
.table { width: 100%; border-collapse: collapse; background: #fff; border: 1px solid #ddd; border-radius: 8px; }
.table th, .table td { padding: 10px 12px; text-align: left; border-bottom: 1px solid #eee; font-size: 14px; vertical-align: middle; }
.table th { color: #666; font-weight: 600; font-size: 12px; text-transform: uppercase; }
.actions-col { text-align: right !important; white-space: nowrap; }
.actions-col .link { margin-left: 12px; }
.danger-link { color: #b00020; }
.inline input { padding: 6px 8px; border: 1px solid #ccc; border-radius: 6px; }
</style>
