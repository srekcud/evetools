import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProductionChain from '@/components/group-industry/ProductionChain.vue'
import { ApiError, apiRequest } from '@/services/api'
import { TRITANIUM } from '../../productionChainNodes'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

enableAutoUnmount(afterEach)

const PROJECT_ID = 'project-hammerhead-batch'
const RECALCULATE_ENDPOINT = `/industry/projects/${PROJECT_ID}/recalculate-plan`
const BOM_ENDPOINT = `/industry/projects/${PROJECT_ID}/bom`
const CHAIN_ENDPOINT = `/industry/projects/${PROJECT_ID}/chain`
const REFUSAL = 'Line Ishtar carries a linked job and cannot be removed'

function answerWith(recalculation: () => unknown): void {
  vi.mocked(apiRequest).mockImplementation(async (endpoint) => {
    if (endpoint === RECALCULATE_ENDPOINT) return recalculation()
    if (endpoint === `/industry/projects/${PROJECT_ID}/jobs-sync`) return { id: PROJECT_ID, intervalSeconds: 1_800, installers: [] }
    if (endpoint === `/industry/projects/${PROJECT_ID}/reactions`) return { id: PROJECT_ID, steps: [] }
    return { id: PROJECT_ID, nodes: [TRITANIUM] }
  })
}

async function mountChain(props: { canRecalculatePlan?: boolean }, recalculation: () => unknown = () => ({ projectId: PROJECT_ID, bomLineCount: 3 })): Promise<VueWrapper> {
  answerWith(recalculation)
  setActivePinia(createPinia())
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  const wrapper = mount(ProductionChain, { props: { projectId: PROJECT_ID, ...props }, global: { plugins: [i18n] } })
  await flushPromises()
  return wrapper
}

function callsTo(endpoint: string): number {
  return vi.mocked(apiRequest).mock.calls.filter(([called]) => called === endpoint).length
}

describe('Production tab, recalculate the plan', () => {
  beforeEach(() => {
    vi.mocked(apiRequest).mockReset()
  })

  it('offers the recalculation only when the viewer may recalculate', async () => {
    const owner = await mountChain({ canRecalculatePlan: true })
    const reader = await mountChain({})

    expect({ owner: owner.find('[data-testid="chain-recalculate-plan"]').exists(), reader: reader.find('[data-testid="chain-recalculate-plan"]').exists() }).toEqual({ owner: true, reader: false })
  })

  it('posts the recalculation then reads the chain again and tells the parent', async () => {
    const wrapper = await mountChain({ canRecalculatePlan: true })
    const chainReadsBefore = callsTo(CHAIN_ENDPOINT)

    await wrapper.get('[data-testid="chain-recalculate-plan"]').trigger('click')
    await flushPromises()

    expect({
      recalculations: callsTo(RECALCULATE_ENDPOINT),
      bomReads: callsTo(BOM_ENDPOINT),
      chainReads: callsTo(CHAIN_ENDPOINT) - chainReadsBefore,
      marked: wrapper.emitted('marked')?.length,
    }).toEqual({ recalculations: 1, bomReads: 1, chainReads: 1, marked: 1 })
  })

  it('shows the reason of a refusal and does not tell the parent', async () => {
    const wrapper = await mountChain({ canRecalculatePlan: true }, () => {
      throw new ApiError(REFUSAL, 400)
    })

    await wrapper.get('[data-testid="chain-recalculate-plan"]').trigger('click')
    await flushPromises()

    expect({ error: wrapper.get('[data-testid="chain-recalculate-plan-error"]').text(), marked: wrapper.emitted('marked') }).toEqual({ error: REFUSAL, marked: undefined })
  })
})
