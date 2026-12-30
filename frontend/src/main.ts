import { createApp } from 'vue'
import { createPinia } from 'pinia'
import router from './router'
import { prefetchRouteChunksOnIntent } from './router/prefetchOnIntent'
import { i18n, loadLocaleMessages } from './i18n'
import App from './App.vue'
import './style.css'
import { installAnalytics, reportComponentError } from './analytics/install'
import { useAuthStore } from './stores/auth'
import { startApp } from './startApp'

const BOOT_SHELL_ID = 'boot-shell'
const BOOT_SHELL_ATTRIBUTE = 'data-boot-shell'

const app = createApp(App)
const pinia = createPinia()

app.use(pinia)
app.use(i18n)
app.config.errorHandler = reportComponentError
installAnalytics(router)

startApp({
  restoreSession: () => useAuthStore().init(),
  loadLocale: () => loadLocaleMessages(i18n.global.locale.value),
  installRouter: () => {
    app.use(router)
    prefetchRouteChunksOnIntent(router)
  },
  mount: () => {
    app.mount('#app')
  },
  routerReady: () => router.isReady(),
  removeShell: () => {
    document.documentElement.removeAttribute(BOOT_SHELL_ATTRIBUTE)
    document.getElementById(BOOT_SHELL_ID)?.remove()
  },
}).catch((error: unknown) => console.error('The first navigation failed:', error))
