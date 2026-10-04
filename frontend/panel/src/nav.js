import { ref } from 'vue'

export const VIEWS = ['inbox', 'team', 'sites']

function parse() {
  const name = window.location.hash.replace(/^#\/?/, '')
  return VIEWS.includes(name) ? name : 'inbox'
}

// The current page lives in the URL hash, so a reload (or a bookmark) returns to the same page.
export const view = ref(parse())

window.addEventListener('hashchange', () => {
  view.value = parse()
})

export function go(name) {
  window.location.hash = `#/${name}`
}
