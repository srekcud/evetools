import { createApp } from 'vue'
import { createPinia } from 'pinia'
import router from './router'
import { prefetchRouteChunksOnIntent } from './router/prefetchOnIntent'
import { i18n, loadLocaleMessages } from './i18n'
import App from './App.vue'
import './style.css'
import { installAnalytics, reportComponentError } from './analytics/install'
import { useAuthStore } from './stores/auth'

const app = createApp(App)
const pinia = createPinia()

app.use(pinia)
app.use(i18n)
app.config.errorHandler = reportComponentError
installAnalytics(router)

function mountApp() {
  app.mount('#app')
}

loadLocaleMessages(i18n.global.locale.value)
  .catch((error: unknown) => console.error('Failed to load the interface language:', error))
  .then(() => {
    app.use(router)
    prefetchRouteChunksOnIntent(router)
    return useAuthStore().init()
  })
  .then(mountApp, mountApp)
