import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import SkeletonRows from '@/components/common/SkeletonRows.vue'
import IndustryWorkshop from '@/components/industry/IndustryWorkshop.vue'
import { forgetKeptMemory } from '@/services/keptAnswers'
import { forgetPendingReads } from '@/services/pendingReads'
import { gatedBackend, type GatedRoutes } from '../../gatedBackend'
import { industryAction } from '../../industryActionFixtures'
import { slotTrackerWithoutCharacters } from '../../industrySlotsFixtures'
import { workshopProject } from '../../industryWorkshopProjectFixtures'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => ({ query: {}, params: {} })) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn(), resolve: vi.fn() })) as never,
}))

const MARKER = '[data-testid="workshop-refreshing"]'

function project(name: string, index: number) {
  return {
    id: `project-${index}`,
    name,
    status: 'in_progress',
    membersCount: 1,
    myRole: 'owner',
    items: [{ typeId: 22456 + index, typeName: name, meLevel: 10, teLevel: 20, runs: 1 }],
    createdAt: `2026-10-0${index + 1}T10:00:00+00:00`,
  }
}

const TWO_PROJECTS = [project('Sabre', 0), project('Widow', 1)]
const THREE_PROJECTS = [...TWO_PROJECTS, project('Hecate', 2)]

function job() {
  return {
    jobId: 612_335_000,
    characterName: 'Ilyra Castell',
    productTypeId: 1000,
    productTypeName: 'Orca',
    activityType: 'manufacturing',
    runs: 1,
    timeLeftSeconds: 3600,
    endDate: '2026-11-08T01:00:00+00:00',
  }
}

const STOCKPILE = {
  stages: {
    component: {
      items: [{ id: 'target-1', typeId: 34, typeName: 'Tritanium', stock: 10, remainingTargetQuantity: 100, suggestedProjectRuns: 3, percent: 10 }],
    },
  },
}

function workshopServing(projects: ReturnType<typeof project>[]): GatedRoutes {
  const bodies: Record<string, unknown> = {
    '/api/industry/actions': [industryAction({ projectId: 'project-0', projectName: 'Sabre run', code: 'record_sale', tab: 'sales', quantity: 3 })],
    '/api/industry/slots': slotTrackerWithoutCharacters([job()]),
    '/api/industry/projects': projects,
    '/api/industry/stockpile-status': STOCKPILE,
    '/api/industry/workshop-projects': [workshopProject({ projectId: 'project-0', profit: { amount: 5_000_000, status: 'final' } })],
  }
  return url => (url in bodies ? { body: bodies[url] } : undefined)
}

const failingWorkshop: GatedRoutes = url => (url.startsWith('/api/industry/') ? { status: 500 } : undefined)

const EARLIER_VISIT_AGE_MS = 60 * 60 * 1000

let backend: ReturnType<typeof gatedBackend>
let current: VueWrapper | null = null

async function openPage(): Promise<VueWrapper> {
  current?.unmount()
  await serve(() => ({ status: 500 }))
  forgetKeptMemory()
  forgetPendingReads()
  backend.hold()
  setActivePinia(createPinia())
  current = mount(IndustryWorkshop, { global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] } })
  await flushPromises()
  return current
}

async function serve(routes: GatedRoutes): Promise<void> {
  backend.serve(routes)
  await flushPromises()
  await flushPromises()
}

async function visitThenReload(): Promise<VueWrapper> {
  await openPage()
  await serve(workshopServing(TWO_PROJECTS))
  vi.setSystemTime(Date.now() + EARLIER_VISIT_AGE_MS)
  return openPage()
}

function count(wrapper: VueWrapper, testId: string): number {
  return wrapper.findAll(`[data-testid="${testId}"]`).length
}

function shown(wrapper: VueWrapper) {
  return {
    projects: count(wrapper, 'workshop-project-row'),
    actions: count(wrapper, 'workshop-action-row'),
    stockpile: count(wrapper, 'workshop-stockpile-row'),
    jobs: count(wrapper, 'workshop-upcoming-job'),
    profits: count(wrapper, 'workshop-profit'),
    marker: wrapper.find(MARKER).exists(),
  }
}

const NOTHING_SHOWN = { projects: 0, actions: 0, stockpile: 0, jobs: 0, profits: 0, marker: false }
const KEPT_SHOWN = { projects: 2, actions: 1, stockpile: 1, jobs: 1, profits: 1, marker: true }

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.setItem('jwt_token', 'token-a')
  current = null
  backend = gatedBackend()
})

afterEach(async () => {
  await serve(() => ({ status: 500 }))
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

describe('IndustryWorkshop kept data', () => {
  it('shows the skeleton with no marker on a first visit, then after a reload the kept data with the marker before any answer', async () => {
    const first = await openPage()
    expect(shown(first)).toEqual(NOTHING_SHOWN)
    expect(first.findComponent(SkeletonRows).exists()).toBe(true)
    await serve(workshopServing(TWO_PROJECTS))

    const reloaded = await openPage()

    expect(shown(reloaded)).toEqual(KEPT_SHOWN)
  })

  it('replaces the kept data with the fresh answer and removes the marker', async () => {
    const wrapper = await visitThenReload()
    expect(shown(wrapper)).toEqual(KEPT_SHOWN)

    await serve(workshopServing(THREE_PROJECTS))

    expect(shown(wrapper)).toEqual({ ...KEPT_SHOWN, projects: 3, marker: false })
  })

  it('shows the error banners without kept rows when the reread fails, and keeps nothing for the next visit', async () => {
    const wrapper = await visitThenReload()
    expect(shown(wrapper)).toEqual(KEPT_SHOWN)

    await serve(failingWorkshop)

    expect(wrapper.find('[data-testid="workshop-projects-error"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="workshop-error"]').exists()).toBe(true)
    expect(shown(wrapper)).toEqual(NOTHING_SHOWN)
    expect(shown(await openPage())).toEqual(NOTHING_SHOWN)
  })

  it('shows nothing kept by another session', async () => {
    expect(shown(await visitThenReload())).toEqual(KEPT_SHOWN)

    localStorage.setItem('jwt_token', 'token-b')
    const wrapper = await openPage()

    expect(shown(wrapper)).toEqual(NOTHING_SHOWN)
    expect(wrapper.findComponent(SkeletonRows).exists()).toBe(true)
  })
})
