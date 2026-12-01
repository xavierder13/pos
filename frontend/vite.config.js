import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import { VitePWA } from 'vite-plugin-pwa'

export default defineConfig({
  plugins: [
    react(),
    // the built app installs as a PWA and loads without a network (the register then sells from its cached
    // catalog and queues sales: src/services/register/offlineStore.js). API calls are never cached here.
    VitePWA({
      registerType: 'autoUpdate',
      injectRegister: 'auto',
      devOptions: { enabled: false },
      includeAssets: ['favicon.svg'],
      manifest: {
        name: 'POS',
        short_name: 'POS',
        start_url: '/register',
        display: 'standalone',
        background_color: '#E9E4E0',
        theme_color: '#172A39',
        icons: [{ src: '/favicon.svg', sizes: 'any', type: 'image/svg+xml', purpose: 'any' }],
      },
      workbox: {
        navigateFallback: '/index.html',
        navigateFallbackDenylist: [/^\/api\//],
        globPatterns: ['**/*.{js,css,html,svg,woff2}'],
        maximumFileSizeToCacheInBytes: 3 * 1024 * 1024,
      },
    }),
  ],
  build: {
    // antd's shared core is one ~500 kB chunk (≈165 kB gzip); pages load lazily
    chunkSizeWarningLimit: 800,
  },
  server: {
    host: '0.0.0.0',   // ← expose to outside the container
    port: 5173,
    watch: {
      usePolling: true  // ← needed for file watching inside Docker
    }
  }
})
