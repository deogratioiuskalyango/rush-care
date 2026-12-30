import { defineConfig } from 'vitest/config'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'

// Dev: the Core API runs on :8001 and is proxied, so the app and API share an origin (no CORS, no cookies across sites).
export default defineConfig({
  plugins: [react(), tailwindcss()],
  server: {
    port: 5173,
    proxy: { '/api': { target: process.env.PHARMAOS_CORE_URL ?? 'http://127.0.0.1:8001', changeOrigin: true } },
  },
  test: { environment: 'jsdom', setupFiles: ['./src/test-setup.ts'], css: false },
})
