import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { createI18n } from 'vue-i18n'
import { createPinia, type Pinia } from 'pinia'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import IndustryModuleTabs, { type IndustryModulePage } from '@/components/industry-module/IndustryModuleTabs.vue'
import { forgetKeptMemory } from '@/services/keptAnswers'
import { markKeptAnswersStaleBySync } from '@/services/keptFreshness'
import { useSyncStore } from '@/stores/sync'
import { EXAMPLE_ACTIONS } from '../../todoPlaceFixtures'
import { callsTo, stubBackend } from '../../backendStub'

const PLACE_ACTIONS_URL = '/api/industry/place-actions'
const TODO_TAB = 'a[href="/industry/todo"]'
const VISITED_PAGES: IndustryModulePage[] = ['workshop', 'projects', 'analysis', 'production', 'factory', 'revenue', 'workshop']

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.setItem('jwt_token', 'token-industry')
  sessionStorage.clear()
  forgetKeptMemory()
})

async function visitPage(active: IndustryModulePage, pinia: Pinia = createPinia()) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:pathMatch(.*)*', component: { template: '<div />' } }],
  })
  await router.push('/industry')
  await router.isReady()
  const wrapper = mount(IndustryModuleTabs, {
    props: { active },
    global: { plugins: [pinia, router, createI18n({ legacy: false, locale: 'en', messages: { en, fr } })] },
  })
  await flushPromises()
  return wrapper
}

describe('IndustryModuleTabs, moving between the pages of the module', () => {
  it('reads the place actions once for seven visits of the module pages and keeps the count on each', async () => {
    const calls = stubBackend({ [`GET ${PLACE_ACTIONS_URL}`]: EXAMPLE_ACTIONS })
    const counts: string[] = []

    for (const page of VISITED_PAGES) {
      const wrapper = await visitPage(page)
      counts.push(wrapper.get(TODO_TAB).text())
      wrapper.unmount()
    }

    expect({ reads: callsTo(calls, 'GET', PLACE_ACTIONS_URL).length, counts }).toEqual({
      reads: 1,
      counts: VISITED_PAGES.map(() => `To do${EXAMPLE_ACTIONS.length}`),
    })
  })

  it('makes no read at all when the visited page is the To do page', async () => {
    const calls = stubBackend({ [`GET ${PLACE_ACTIONS_URL}`]: EXAMPLE_ACTIONS })

    await visitPage('todo')

    expect(callsTo(calls, 'GET', PLACE_ACTIONS_URL)).toHaveLength(0)
  })

  it('does not read again on an industry-project event and reads once on the next page', async () => {
    const calls = stubBackend({ [`GET ${PLACE_ACTIONS_URL}`]: EXAMPLE_ACTIONS })
    const pinia = createPinia()
    await visitPage('workshop', pinia)

    markKeptAnswersStaleBySync('industry-project')
    useSyncStore(pinia).syncStatus = {
      'industry-project': { syncType: 'industry-project', status: 'completed', progress: 100, message: null, data: null, timestamp: '2026-12-30T10:00:00+00:00' },
    }
    await flushPromises()
    const readsOnTheSamePage = callsTo(calls, 'GET', PLACE_ACTIONS_URL).length
    await visitPage('projects')

    expect({ readsOnTheSamePage, readsAfterTheNextPage: callsTo(calls, 'GET', PLACE_ACTIONS_URL).length }).toEqual({
      readsOnTheSamePage: 1,
      readsAfterTheNextPage: 2,
    })
  })
})
