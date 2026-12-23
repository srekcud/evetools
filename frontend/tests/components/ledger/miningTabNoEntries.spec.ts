import { enableAutoUnmount } from '@vue/test-utils'
import en from '@/i18n/locales/en.json'
import type { MiningStats } from '@/stores/ledger'
import { apiRequest } from '@/services/api'
import { cardShare, cardValue, mountTab, respondWith } from './miningLedgerHarness'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const EMPTY_PERIOD_STATS: MiningStats = {
  period: { from: '2026-09-22', to: '2026-10-22', days: 30 },
  totals: { totalValue: 0, totalQuantity: 0 },
  byUsage: {},
  iskPerDay: 0,
  missingPriceTypeIds: [],
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
})

describe('MiningTab main system without any entry', () => {
  it('shows the main system and its share as unknown, never a dash or 0%', async () => {
    respondWith(() => Promise.resolve(EMPTY_PERIOD_STATS), () => Promise.resolve([]))
    const wrapper = await mountTab()

    expect(cardValue(wrapper, en.ledger.mining.mainSystem).textContent?.trim()).toBe('?Unknown value')
    expect(cardShare(wrapper, en.ledger.mining.mainSystem).textContent?.trim()).toBe('?Unknown value')
  })
})
