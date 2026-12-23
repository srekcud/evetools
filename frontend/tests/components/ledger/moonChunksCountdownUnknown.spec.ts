import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import MoonChunksTab from '@/components/ledger/MoonChunksTab.vue'
import { i18nPlugin } from './miningLedgerHarness'
import { EXPLODED_CHUNK, NOW, ROCK_HOLLOW_CHUNK, SYNCED_CORPORATION, response } from './moonChunksHarness'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const NO_COUNTDOWN_REASON = 'Exploded chunk: no countdown'

enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] })
  vi.setSystemTime(new Date(NOW))
  vi.mocked(apiRequest).mockReset()
})

afterEach(() => {
  vi.useRealTimers()
})

async function mountTab() {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
    if (endpoint === '/mining/corporation-extractions') return Promise.resolve(response(SYNCED_CORPORATION))
    return Promise.resolve(null)
  })
  const wrapper = mount(MoonChunksTab, { global: { plugins: [i18nPlugin()] } })
  await flushPromises()
  return wrapper
}

function countdown(wrapper: Awaited<ReturnType<typeof mountTab>>, extractionId: string) {
  return wrapper.get(`[data-extraction-id="${extractionId}"] [data-cell="countdown"]`)
}

describe('MoonChunksTab countdown of an exploded chunk', () => {
  it('shows an unknown value with the reason instead of a dash', async () => {
    const wrapper = await mountTab()

    const cell = countdown(wrapper, EXPLODED_CHUNK.id)
    expect(cell.text()).toBe(`?Unknown value: ${NO_COUNTDOWN_REASON}`)
    expect(cell.get('[title]').attributes('title')).toBe(NO_COUNTDOWN_REASON)
  })

  it('keeps the countdown of a chunk still extracting', async () => {
    const wrapper = await mountTab()

    expect(countdown(wrapper, ROCK_HOLLOW_CHUNK.id).text()).toBe('1h 00m')
  })
})
