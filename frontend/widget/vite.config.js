import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

// The widget ships as ONE self-contained file (dist/widget.js) that a customer includes with a <script> tag.
// Styles live inside the component's shadow root (see Widget.ce.vue), so there is no separate CSS file.
export default defineConfig({
  plugins: [vue()],
  // Library builds do not replace this the way app builds do, and a browser has no `process`.
  define: { 'process.env.NODE_ENV': JSON.stringify('production') },
  build: {
    lib: {
      entry: 'src/embed.js',
      name: 'ChatWidget',
      formats: ['iife'],
      fileName: () => 'widget.js',
    },
  },
  // `npm run demo` serves dist/ (widget.js plus the demo customer page copied from public/).
  preview: { host: true, port: 5174, strictPort: true },
})
