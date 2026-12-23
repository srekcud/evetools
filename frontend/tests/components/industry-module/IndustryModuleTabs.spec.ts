import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { createI18n } from 'vue-i18n'
import { createPinia } from 'pinia'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import IndustryModuleTabs, { type IndustryModulePage } from '@/components/industry-module/IndustryModuleTabs.vue'
import appRouter from '@/router'
import { allNavEntries } from '@/constants/sidebarNavigation'
import { EXAMPLE_ACTIONS } from '../../todoPlaceFixtures'
import { FailedAnswer, stubBackend, type BackendAnswer } from '../../backendStub'

const PLACE_ACTIONS_ENDPOINT = 'GET /api/industry/place-actions'
const TODO_TAB = 'a[href="/industry/todo"]'

const FACTORY_PATH = '/industry/factory'

const PAGES: Array<[IndustryModulePage, string]> = [
  ['workshop', '/industry'],
  ['todo', '/industry/todo'],
  ['projects', '/industry/projects'],
  ['analysis', '/industry/analysis'],
  ['production', '/industry/production'],
  ['factory', FACTORY_PATH],
  ['revenue', '/industry/revenue'],
]

enableAutoUnmount(afterEach)

async function mountTabs(active: IndustryModulePage, locale: 'en' | 'fr' = 'en', answers: Record<string, BackendAnswer> = {}) {
  stubBackend(answers)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/industry', name: 'industry', component: { template: '<div />' } },
      { path: '/industry/todo', name: 'industry-todo', component: { template: '<div />' } },
      { path: '/industry/projects', name: 'industry-projects', component: { template: '<div />' } },
      { path: '/industry/analysis', name: 'industry-analysis', component: { template: '<div />' } },
      { path: '/industry/production', name: 'industry-production', component: { template: '<div />' } },
      { path: '/industry/revenue', name: 'industry-revenue', component: { template: '<div />' } },
      { path: FACTORY_PATH, name: 'industry-factory', component: { template: '<div />' } },
    ],
  })
  await router.push('/industry')
  await router.isReady()
  const wrapper = mount(IndustryModuleTabs, {
    props: { active },
    global: { plugins: [createPinia(), router, createI18n({ legacy: false, locale, messages: { en, fr } })] },
  })
  await flushPromises()
  return wrapper
}

describe('IndustryModuleTabs', () => {
  it('links the seven pages of the module in order', async () => {
    const wrapper = await mountTabs('workshop')

    expect(wrapper.findAll('a[title]').map(link => link.attributes('href'))).toEqual(PAGES.map(([, path]) => path))
  })

  it.each([
    ['en', ['Workshop', 'To do', 'Projects', 'Analysis', 'Production', 'Factory and stock', 'Revenue']],
    ['fr', ['Atelier', 'À faire', 'Projets', 'Analyse', 'Production', 'Usine et stock', 'Revenus']],
  ] as const)('labels the seven pages in %s', async (locale, labels) => {
    const wrapper = await mountTabs('workshop', locale)

    expect(wrapper.findAll('a[title]').map(link => link.text().trim())).toEqual(labels)
  })

  it.each(PAGES)('marks only the %s tab as the current page', async (active, path) => {
    const wrapper = await mountTabs(active)

    const current = wrapper.findAll('a').filter(link => link.attributes('aria-current') === 'page')
    expect(current.map(link => link.attributes('href'))).toEqual([path])
  })

  it('puts the Factory and stock page behind the sign-in', () => {
    const route = appRouter.getRoutes().find(candidate => candidate.name === 'industry-factory')

    expect(route?.path).toBe(FACTORY_PATH)
    expect(route?.meta.requiresAuth).toBe(true)
  })

  it('builds its tabs from the module pages of the navigation map, leaving out the secondary pages', async () => {
    const wrapper = await mountTabs('workshop')

    const industry = allNavEntries.find(module => module.id === 'industry')
    const tabRoutes = (industry?.pages ?? []).filter(page => page.secondary !== true).map(page => page.route)
    expect(wrapper.findAll('a[title]').map(link => link.attributes('href'))).toEqual(tabRoutes)
    expect(wrapper.findAll('a').map(link => link.attributes('href'))).not.toContain('/industry/skills')
    expect(wrapper.findAll('a').map(link => link.attributes('href'))).not.toContain('/industry/hangars')
  })

  it('shows the number of actions waiting on the To do tab only', async () => {
    const wrapper = await mountTabs('workshop', 'en', { [PLACE_ACTIONS_ENDPOINT]: EXAMPLE_ACTIONS })

    expect(wrapper.get(TODO_TAB).text()).toBe(`To do${EXAMPLE_ACTIONS.length}`)
    expect(wrapper.findAll('a[title]').filter(link => link.attributes('href') !== '/industry/todo').map(link => link.text().trim()))
      .toEqual(['Workshop', 'Projects', 'Analysis', 'Production', 'Factory and stock', 'Revenue'])
  })

  it('hides the count when no action is waiting', async () => {
    const wrapper = await mountTabs('workshop', 'en', { [PLACE_ACTIONS_ENDPOINT]: [] })

    expect(wrapper.get(TODO_TAB).text()).toBe('To do')
  })

  it('shows a question mark on the To do tab when the actions cannot be read', async () => {
    const wrapper = await mountTabs('workshop', 'en', { [PLACE_ACTIONS_ENDPOINT]: new FailedAnswer(500) })

    expect(wrapper.get(TODO_TAB).text()).toBe('To do?')
  })

  it('shows no count while the actions are still loading', async () => {
    const wrapper = await mountTabs('workshop')

    expect(wrapper.get(TODO_TAB).text()).toBe('To do')
  })
})
