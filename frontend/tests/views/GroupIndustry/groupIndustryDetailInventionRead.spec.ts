import { enableAutoUnmount, flushPromises, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import type { ProjectInventionProduct } from '@/stores/group-industry/types'
import { deferred } from '../../deferred'
import {
  cockpitOf,
  isSectionOpen,
  mountCockpitDetail,
  nextAction,
  nyxProject,
  NYX_INVENTION_PRODUCTS,
  PROJECT_PATH,
  route,
  sectionSelector,
  sectionToggleSelector,
  type CockpitAnswers,
} from './projectCockpitFixtures'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const INVENTION_PATH = `${PROJECT_PATH}/invention`
const INVENTION_ERROR = '[data-testid="invention-error"]'
const READ_CAP_AGAINST_A_LOOP = 25
const MAX_READS_OF_ONE_VISIT = 3

function failingReadThatStopsAnswering(): Promise<ProjectInventionProduct[]> {
  let reads = 0
  return {
    then: (_resolve: unknown, reject: (reason: Error) => void) => {
      reads += 1
      if (reads <= READ_CAP_AGAINST_A_LOOP) reject(new Error('Invention unavailable'))
    },
  } as unknown as Promise<ProjectInventionProduct[]>
}

async function mountOn(answers: Partial<CockpitAnswers>): Promise<VueWrapper> {
  route.query = {}
  return mountCockpitDetail({
    project: nyxProject('in_progress', 'owner', { membersCount: 1, pendingContributionCount: 0, solo: true }),
    cockpit: cockpitOf('in_progress', nextAction({ code: 'nothing_to_do' })),
    members: [],
    ...answers,
  })
}

function inventionReads(): number {
  return vi.mocked(apiRequest).mock.calls.filter(([endpoint]) => String(endpoint).split('?')[0] === INVENTION_PATH).length
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  route.query = {}
  vi.mocked(apiRequest).mockReset()
})

describe('project detail invention section while the invention read is in progress', () => {
  it('stays open after a click on its tab until the products arrive', async () => {
    const products = deferred<ProjectInventionProduct[]>()
    const wrapper = await mountOn({ invention: products.promise })

    await wrapper.find(sectionToggleSelector('invention')).trigger('click')
    await flushPromises()
    const whileLoading = isSectionOpen(wrapper, 'invention')

    products.resolve(NYX_INVENTION_PRODUCTS)
    await flushPromises()

    expect({ whileLoading, afterLoading: isSectionOpen(wrapper, 'invention') }).toEqual({ whileLoading: true, afterLoading: true })
  })

  it('is hidden once the read answers that no product is invented', async () => {
    const products = deferred<ProjectInventionProduct[]>()
    const wrapper = await mountOn({ invention: products.promise })

    products.resolve([])
    await flushPromises()

    expect(wrapper.find(sectionSelector('invention')).exists()).toBe(false)
  })
})

describe('project detail invention section when the invention read fails', () => {
  it('shows the error in the open tab and does not read again on its own', async () => {
    const wrapper = await mountOn({ invention: failingReadThatStopsAnswering() })

    await wrapper.find(sectionToggleSelector('invention')).trigger('click')
    await flushPromises()
    const readsAfterOpening = inventionReads()
    await flushPromises()
    await flushPromises()

    expect({
      open: isSectionOpen(wrapper, 'invention'),
      error: wrapper.find(INVENTION_ERROR).exists() ? wrapper.find(INVENTION_ERROR).text() : null,
      readsStayStable: inventionReads() === readsAfterOpening,
      fewReads: readsAfterOpening <= MAX_READS_OF_ONE_VISIT,
    }).toEqual({
      open: true,
      error: expect.stringContaining('Invention unavailable'),
      readsStayStable: true,
      fewReads: true,
    })
  })
})
