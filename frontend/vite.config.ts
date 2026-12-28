/// <reference types="vitest/config" />
import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import { resolve } from 'path'

const DEFAULT_TEST_WORKERS = 4

export default defineConfig({
  plugins: [vue()],
  resolve: {
    alias: {
      '@': resolve(__dirname, 'src'),
    },
  },
  test: {
    environment: 'happy-dom',
    environmentOptions: {
      happyDOM: { settings: { enableIframePageLoading: true } },
    },
    globals: true,
    maxWorkers: Number(process.env.VITEST_MAX_WORKERS ?? DEFAULT_TEST_WORKERS),
    include: ['tests/**/*.spec.ts'],
    setupFiles: ['tests/setup/clearBrowserStorage.ts', 'tests/setup/blockRealNetwork.ts', 'tests/setup/forgetPendingReads.ts', 'tests/setup/loadLocales.ts'],
  },
  appType: 'spa',
  server: {
    port: 5173,
    allowedHosts: ['localhost', 'evetools.local', 'frontend'],
    proxy: {
      '/api': {
        target: 'http://app:80',
        changeOrigin: true,
      },
      // Mercure real-time hub
      '/.well-known/mercure': {
        target: 'http://app:80',
        changeOrigin: true,
      },
      // Proxy auth routes to backend, but NOT /auth/eve/callback (handled by Vue router)
      '/auth': {
        target: 'http://app:80',
        changeOrigin: true,
        bypass: (req) => {
          // Don't proxy the OAuth callback - let Vue router handle it
          if (req.url?.startsWith('/auth/eve/callback')) {
            return '/index.html'
          }
          return undefined
        },
      },
    },
  },
})
