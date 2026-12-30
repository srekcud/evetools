import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProductionChain from '@/components/group-industry/ProductionChain.vue'
import { apiRequest } from '@/services/api'
import { useSyncStore } from '@/stores/sync'
import type { ChainNode } from '@/stores/group-industry/types'
import { chainNode } from '../../productionChainNodes'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

enableAutoUnmount(afterEach)

const PROJECT_ID = 'project-hammerhead-batch'
const SLOTS_ENDPOINT = '/industry/slots'
const CHAIN_ENDPOINT = `/industry/projects/${PROJECT_ID}/chain`
const JOBS_SYNC_ENDPOINT = `/industry/projects/${PROJECT_ID}/jobs-sync`
const MATCH_JOBS_ENDPOINT = `/industry/projects/${PROJECT_ID}/match-jobs`

const LINE: ChainNode = chainNode({
  id: 'line',
  stage: 'product',
  typeId: 11_529,
  typeName: 'Hammerhead I',
  activity: 'manufacturing',
  runs: 5,
  status: 'todo',
  jobs: [],
})

function answerEverything(): void {
  vi.mocked(apiRequest).mockImplementation(async (endpoint) => {
    if (endpoint === MATCH_JOBS_ENDPOINT) return { failedCharacters: [], failedLines: [] }
    if (endpoint === `/industry/projects/${PROJECT_ID}/reactions`) return { id: PROJECT_ID, steps: [] }
    if (endpoint === `/industry/projects/${PROJECT_ID}/bom`) return { items: [] }
    return { id: PROJECT_ID, nodes: [LINE] }
  })
}

async function mountChain(canMatchJobs = false): Promise<VueWrapper> {
  answerEverything()
  setActivePinia(createPinia())
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  const wrapper = mount(ProductionChain, { props: { projectId: PROJECT_ID, canMatchJobs }, global: { plugins: [i18n] } })
  await flushPromises()
  return wrapper
}

function callsTo(endpoint: string): number {
  return vi.mocked(apiRequest).mock.calls.filter(([called]) => called === endpoint).length
}

describe('Production chain section, the slot tracker is not read', () => {
  beforeEach(() => {
    vi.mocked(apiRequest).mockReset()
  })

  it('makes no industry/slots request when it opens', async () => {
    await mountChain()

    expect(callsTo(SLOTS_ENDPOINT)).toBe(0)
  })

  it('makes no industry/slots request after Match jobs', async () => {
    const wrapper = await mountChain(true)

    await wrapper.get('[data-testid="chain-match-jobs"]').trigger('click')
    await flushPromises()

    expect(callsTo(SLOTS_ENDPOINT)).toBe(0)
  })

  it('makes no industry/slots request on a sync event of its project', async () => {
    await mountChain()

    useSyncStore().syncStatus['industry-project'] = {
      syncType: 'industry-project',
      status: 'completed',
      progress: 100,
      message: null,
      data: { projectId: PROJECT_ID },
      timestamp: '2026-12-30T10:00:00+00:00',
    }
    await flushPromises()

    expect(callsTo(SLOTS_ENDPOINT)).toBe(0)
  })

  it('still reads the chain and the jobs sync of its project on a sync event', async () => {
    await mountChain()
    const chainReadsBefore = callsTo(CHAIN_ENDPOINT)
    const jobsSyncReadsBefore = callsTo(JOBS_SYNC_ENDPOINT)

    useSyncStore().syncStatus['industry-project'] = {
      syncType: 'industry-project',
      status: 'completed',
      progress: 100,
      message: null,
      data: { projectId: PROJECT_ID },
      timestamp: '2026-12-30T10:00:00+00:00',
    }
    await flushPromises()

    expect({
      chainReads: callsTo(CHAIN_ENDPOINT) - chainReadsBefore,
      jobsSyncReads: callsTo(JOBS_SYNC_ENDPOINT) - jobsSyncReadsBefore,
    }).toEqual({ chainReads: 1, jobsSyncReads: 1 })
  })
})
