<script setup>
import { onMounted, ref } from 'vue'
import { ConflictError, ForbiddenError, NotFoundError, UnauthorizedError, ValidationError, createSite, deleteSite, listSites, updateSite } from './api'
import ConfirmDialog from './ConfirmDialog.vue'

const WIDGET_URL = import.meta.env.VITE_WIDGET_URL ?? 'http://localhost:5174/widget.js'
const API_URL = import.meta.env.VITE_API_URL

const sites = ref([])
const loading = ref(true)
const notice = ref('')
const error = ref('')
const copied = ref(null)

// One editable draft per site: { name, origins (text, one per line), errors, saving }.
const drafts = ref({})

const parseOrigins = (text) => text.split('\n').map((line) => line.trim()).filter(Boolean)
const originsText = (site) => (site.allowed_origins ?? []).join('\n')

function snippet(site) {
  return `<script src="${WIDGET_URL}" data-site-key="${site.site_key}" data-api-url="${API_URL}" async><\/script>`
}

function draftFor(site) {
  drafts.value[site.id] ??= { name: site.name, origins: originsText(site), errors: [], saving: false }
  return drafts.value[site.id]
}

function adopt(site) {
  const i = sites.value.findIndex((s) => s.id === site.id)
  if (i === -1) sites.value.push(site)
  else sites.value[i] = site
  drafts.value[site.id] = { name: site.name, origins: originsText(site), errors: [], saving: false }
}

/** Turn the server's validation errors into readable lines ("allowed_origins.2" is line 3). */
function describe(errors) {
  return Object.entries(errors).flatMap(([field, messages]) => {
    const line = field.match(/^allowed_origins\.(\d+)$/)
    const label = line ? `Line ${Number(line[1]) + 1}` : field === 'allowed_origins' ? 'Origins' : field === 'name' ? 'Name' : field
    return messages.map((message) => `${label}: ${message}`)
  })
}

function report(e) {
  if (e instanceof UnauthorizedError) return
  if (e instanceof ForbiddenError || e instanceof NotFoundError || e instanceof ConflictError) error.value = e.message
  else error.value = 'Something went wrong. Please try again.'
}

// ---- create ------------------------------------------------------------------------------------
const creating = ref(false)
const createForm = ref({ name: '', origins: '' })
const createErrors = ref([])
const createBusy = ref(false)

function openCreate() {
  createForm.value = { name: '', origins: '' }
  createErrors.value = []
  creating.value = true
}

async function create() {
  createErrors.value = []
  createBusy.value = true
  try {
    const site = await createSite({ name: createForm.value.name, allowed_origins: parseOrigins(createForm.value.origins) })
    adopt(site)
    notice.value = `Site "${site.name}" created. Copy its install snippet below.`
    creating.value = false
  } catch (e) {
    if (e instanceof ValidationError) createErrors.value = describe(e.errors)
    else report(e)
  } finally {
    createBusy.value = false
  }
}

// ---- save / delete -----------------------------------------------------------------------------
async function save(site) {
  const draft = draftFor(site)
  draft.errors = []
  draft.saving = true
  error.value = ''
  try {
    adopt(await updateSite(site.id, { name: draft.name, allowed_origins: parseOrigins(draft.origins) }))
    notice.value = `Site "${draft.name}" saved. The change applies immediately.`
  } catch (e) {
    if (e instanceof ValidationError) draft.errors = describe(e.errors)
    else report(e)
  } finally {
    draft.saving = false
  }
}

const removing = ref(null)

async function confirmRemove() {
  const site = removing.value
  removing.value = null
  error.value = ''
  try {
    await deleteSite(site.id)
    sites.value = sites.value.filter((s) => s.id !== site.id)
    notice.value = `Site "${site.name}" was deleted.`
  } catch (e) {
    report(e)
  }
}

async function copy(id, text) {
  try {
    await navigator.clipboard.writeText(text)
    copied.value = id
    setTimeout(() => (copied.value = null), 2000)
  } catch {
    // clipboard unavailable: the text is selectable in the box
  }
}

onMounted(async () => {
  try {
    sites.value = await listSites()
  } catch (e) {
    report(e)
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <section class="page">
    <header class="page-head">
      <h1>Sites</h1>
      <button type="button" @click="openCreate">Add site</button>
    </header>

    <p class="hint">
      A site is a website that shows your chat widget. Only the origins listed for it can use its key;
      a site with no origins is switched off.
    </p>

    <p v-if="notice" class="notice" role="status">{{ notice }}</p>
    <p v-if="error" class="error" role="alert">{{ error }}</p>

    <form v-if="creating" class="card form" @submit.prevent="create">
      <h2>Add a site</h2>
      <label>Name <input v-model="createForm.name" maxlength="50" required /></label>
      <label>
        Allowed origins (one per line)
        <textarea v-model="createForm.origins" rows="3" placeholder="https://shop.example.com&#10;https://*.example.org" />
      </label>
      <small class="hint">Scheme, host and port only: no path, no trailing slash. <code>*.</code> matches subdomains.</small>
      <ul v-if="createErrors.length" class="error list" role="alert"><li v-for="line in createErrors" :key="line">{{ line }}</li></ul>
      <div class="row">
        <button type="submit" :disabled="createBusy">Create site</button>
        <button type="button" class="secondary" @click="creating = false">Cancel</button>
      </div>
    </form>

    <p v-if="loading" class="muted">Loading…</p>
    <p v-else-if="!sites.length" class="muted">No sites yet.</p>

    <article v-for="site in sites" :key="site.id" class="card site" :data-site="site.name">
      <div class="site-head">
        <strong>{{ site.name }}</strong>
        <span class="chip" :class="site.allowed_origins.length ? 'on' : 'off'">
          {{ site.allowed_origins.length ? 'Active' : 'Off: no allowed origins' }}
        </span>
        <span class="muted">{{ site.conversations_count ?? 0 }} conversation(s)</span>
      </div>

      <div class="form">
        <label>Name <input v-model="draftFor(site).name" maxlength="50" /></label>
        <label>
          Allowed origins (one per line)
          <textarea v-model="draftFor(site).origins" rows="3" :aria-label="`Allowed origins of ${site.name}`" />
        </label>
        <ul v-if="draftFor(site).errors.length" class="error list" role="alert">
          <li v-for="line in draftFor(site).errors" :key="line">{{ line }}</li>
        </ul>
        <p v-if="!parseOrigins(draftFor(site).origins).length" class="warn">
          With no origins this site accepts no visitors: its widget will not appear anywhere.
        </p>
        <div class="row">
          <button type="button" :disabled="draftFor(site).saving" @click="save(site)">Save</button>
          <button type="button" class="secondary danger-text" @click="removing = site">Delete site</button>
        </div>
        <small v-if="site.conversations_count" class="hint">Deleting is refused while a site has conversations; clear its origins to switch it off.</small>
      </div>

      <details class="install">
        <summary>Install on a website</summary>
        <p class="hint">Paste this before <code>&lt;/body&gt;</code>. The page's origin must be in the list above.</p>
        <textarea readonly rows="3" :value="snippet(site)" :aria-label="`Install snippet of ${site.name}`" />
        <button type="button" class="secondary" @click="copy(site.id, snippet(site))">{{ copied === site.id ? 'Copied' : 'Copy snippet' }}</button>
      </details>
    </article>

    <ConfirmDialog
      v-if="removing"
      title="Delete site"
      :message="`Delete “${removing.name}”? Its widget stops working everywhere. This cannot be undone.`"
      confirm-label="Delete site"
      danger
      @confirm="confirmRemove"
      @cancel="removing = null"
    />
  </section>
</template>

<style>
.site { max-width: 640px; }
.site-head { display: flex; align-items: center; gap: 12px; margin-bottom: 10px; flex-wrap: wrap; }
.chip { padding: 2px 10px; border-radius: 10px; font-size: 12px; }
.chip.on { background: #dcfce7; color: #166534; }
.chip.off { background: #fee2e2; color: #991b1b; }
.warn { margin: 0; color: #92400e; background: #fef3c7; padding: 6px 10px; border-radius: 6px; font-size: 13px; }
.list { margin: 0; padding-left: 18px; }
.danger-text { color: #b00020 !important; }
.install { margin-top: 12px; }
.install summary { cursor: pointer; color: #4f46e5; font-size: 14px; }
.install textarea { width: 100%; box-sizing: border-box; margin: 8px 0; font-family: ui-monospace, monospace; font-size: 12px; padding: 8px; border: 1px solid #ccc; border-radius: 6px; }
</style>
