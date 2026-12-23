import { flushPromises, mount } from '@vue/test-utils'
import type { Window as HappyDomWindow } from 'happy-dom'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import { createMemoryHistory, createRouter } from 'vue-router'
import { MODULE_LAST_PAGE_STORAGE_KEY } from '@/composables/useModuleLastPage'
import en from '@/i18n/locales/en.json'
import MainLayout from '@/layouts/MainLayout.vue'

export const WIDE_VIEWPORT_WIDTH = 1440
export const PAGE_CONTENT_SELECTOR = '[data-testid="page-content"]'
export const MINING_SITE_PATH = '/mining/sites/6c1d90a4-3b7e-4f21-9d58-0a2e7c4b1f63'

const navigationRoutes = [
  '/dashboard',
  '/balance',
  '/industry',
  '/industry/projects',
  '/industry/projects/p1',
  '/industry/analysis',
  '/industry/production',
  '/appraisal',
  '/planetary',
  '/mining/operations',
  '/mining/moons',
  '/mining/sites',
  MINING_SITE_PATH,
  '/pve/revenue',
  '/pve/escalations',
  '/market',
  '/contracts',
  '/assets',
  '/characters',
  '/settings',
  '/settings/industry',
  '/admin',
]

interface ApiAnswer {
  status: number
  body: unknown
}

interface MainLayoutMountOptions {
  viewportWidth?: number
  storedCollapsedGroups?: string
  storedHiddenModules?: string[]
  storedModuleLastPage?: string
  industryActionsAnswer?: ApiAnswer
  esiStatusAnswer?: ApiAnswer | 'network-error'
  isAdministrator?: boolean
}

export const ESI_STATUS_URL = 'https://esi.evetech.net/latest/status/?datasource=tranquility'

export const INDUSTRY_ACTIONS_URL = '/api/industry/actions'

function stubbedApiAnswer(url: string, isAdministrator: boolean): unknown {
  if (url === '/api/industry/projects' || url === INDUSTRY_ACTIONS_URL) {
    return []
  }
  if (url.startsWith('/api/industry/search?q=')) {
    return { results: [] }
  }
  return { hasAccess: isAdministrator, characterName: null }
}

export function setViewportWidth(width: number): void {
  (window as unknown as HappyDomWindow).happyDOM.setViewport({ width })
}

export async function mountMainLayoutAt(
  path: string,
  { viewportWidth = WIDE_VIEWPORT_WIDTH, storedCollapsedGroups, storedHiddenModules, storedModuleLastPage, industryActionsAnswer, esiStatusAnswer, isAdministrator = false }: MainLayoutMountOptions = {},
) {
  localStorage.clear()
  if (storedHiddenModules !== undefined) {
    localStorage.setItem('evetools_hidden_modules', JSON.stringify(storedHiddenModules))
  }
  if (storedCollapsedGroups !== undefined) {
    localStorage.setItem('evetools_nav_collapsed', storedCollapsedGroups)
  }
  if (storedModuleLastPage !== undefined) {
    localStorage.setItem(MODULE_LAST_PAGE_STORAGE_KEY, storedModuleLastPage)
  }
  setViewportWidth(viewportWidth)
  const pinia = createPinia()
  setActivePinia(pinia)
  vi.stubGlobal('fetch', vi.fn(async (input: RequestInfo | URL) => {
    const url = String(input)
    if (url === ESI_STATUS_URL && esiStatusAnswer === 'network-error') {
      throw new TypeError('network down')
    }
    if (url === ESI_STATUS_URL && esiStatusAnswer !== undefined) {
      return new Response(JSON.stringify(esiStatusAnswer.body), { status: esiStatusAnswer.status })
    }
    if (url === INDUSTRY_ACTIONS_URL && industryActionsAnswer !== undefined) {
      return new Response(JSON.stringify(industryActionsAnswer.body), { status: industryActionsAnswer.status })
    }
    return new Response(JSON.stringify(stubbedApiAnswer(url, isAdministrator)), { status: 200 })
  }))
  const router = createRouter({
    history: createMemoryHistory(),
    routes: navigationRoutes.map(route => ({ path: route, component: { template: '<div />' } })),
  })
  await router.push(path)
  await router.isReady()
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
  const wrapper = mount(MainLayout, {
    attachTo: document.body,
    slots: { default: '<p data-testid="page-content">Page content</p>' },
    global: {
      plugins: [pinia, i18n, router],
      stubs: { NotificationBell: true, LegalFooter: true, LoadingSpinner: true },
    },
  })
  await flushPromises()
  return { wrapper, router }
}
