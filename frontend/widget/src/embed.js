// Must stay the first import: it snapshots globals before pusher-js (pulled in by the widget) changes them.
import { restoreGlobals } from './preserve-globals'
import { defineCustomElement } from 'vue'
import Widget from './Widget.ce.vue'

restoreGlobals()

// Must be read synchronously: it is null once the script has finished running.
const script = document.currentScript || document.querySelector('script[data-site-key]')

const TAG = 'chat-widget'

if (!customElements.get(TAG)) {
  customElements.define(TAG, defineCustomElement(Widget))
}

function mount() {
  const siteKey = script?.dataset.siteKey
  const apiUrl = script?.dataset.apiUrl

  if (!siteKey || !apiUrl) {
    console.error('[chat-widget] The script tag needs data-site-key and data-api-url attributes.')
    return
  }

  if (document.querySelector(TAG)) return

  const element = document.createElement(TAG)
  element.setAttribute('site-key', siteKey)
  element.setAttribute('api-url', apiUrl)
  document.body.appendChild(element)
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', mount)
} else {
  mount()
}
