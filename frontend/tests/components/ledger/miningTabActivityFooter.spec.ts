import { enableAutoUnmount } from '@vue/test-utils'
import en from '@/i18n/locales/en.json'
import type { MiningStats } from '@/stores/ledger'
import { apiRequest } from '@/services/api'
import MiningRevenueGrid from '@/components/revenue/MiningRevenueGrid.vue'
import { JITA_SYSTEM_ID, card, cardValue, miningEntry, mountTab, respondWith } from './miningLedgerHarness'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const LONG_SYSTEM_NAME = 'Aldranette-Valdemar de la Ceinture Extérieure des Anomalies Spodumain'
const LONG_SYSTEM_ID = 30_009_999
const FIGURE_LABELS = [en.ledger.mining.iskPerActiveDay, en.ledger.mining.minedVolume, en.ledger.mining.mainSystem]

const KNOWN_MINING_STATS: MiningStats = {
  period: { from: '2026-09-22', to: '2026-10-22', days: 30 },
  totals: { totalValue: 3_300_000, totalQuantity: 16_500 },
  byUsage: {},
  iskPerDay: 110_000,
  missingPriceTypeIds: [],
}

const JITA_ENTRY = miningEntry({ id: 'jita', solarSystemId: JITA_SYSTEM_ID, solarSystemName: 'Jita', totalValue: 2_400_000, quantity: 12_000, usage: 'sold' })
const LONG_SYSTEM_ENTRY = miningEntry({ id: 'long', solarSystemId: LONG_SYSTEM_ID, solarSystemName: LONG_SYSTEM_NAME, totalValue: 3_000_000, quantity: 4_500, usage: 'sold' })

enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
})

describe('MiningTab activity figures under the revenue grid', () => {
  it('shows the three figures as one band belonging to the revenue grid, not as separate cards', async () => {
    respondWith(() => Promise.resolve(KNOWN_MINING_STATS), () => Promise.resolve([JITA_ENTRY]))

    const wrapper = await mountTab()

    const band = wrapper.findComponent(MiningRevenueGrid).find('[data-testid="figure-band-group"]')
    expect({
      insideGrid: band.exists(),
      cells: band.findAll('[data-testid^="figure-band-cell-"]').map(cell => cell.get('[data-testid="figure-band-label"]').text()),
      cards: wrapper.findAll('div.rounded-xl').filter(div => FIGURE_LABELS.includes(div.find('span').exists() ? div.get('span').text() : '')).length,
    }).toEqual({
      insideGrid: true,
      cells: FIGURE_LABELS,
      cards: 0,
    })
  })

  it('keeps the figures visible while the revenue grid itself is still loading', async () => {
    respondWith(() => Promise.resolve(KNOWN_MINING_STATS), () => Promise.resolve([JITA_ENTRY]), () => new Promise(() => {}))

    const wrapper = await mountTab()

    expect(cardValue(wrapper, en.ledger.mining.minedVolume).textContent?.trim()).toBe('16,500')
  })

  it('shows a long main system name in full, wrapped and with a tooltip, never truncated', async () => {
    respondWith(() => Promise.resolve(KNOWN_MINING_STATS), () => Promise.resolve([LONG_SYSTEM_ENTRY, JITA_ENTRY]))

    const wrapper = await mountTab()

    const value = cardValue(wrapper, en.ledger.mining.mainSystem)
    expect({
      text: value.textContent?.trim(),
      title: value.getAttribute('title'),
      truncated: value.classList.contains('truncate'),
    }).toEqual({ text: LONG_SYSTEM_NAME, title: LONG_SYSTEM_NAME, truncated: false })
  })

  it('marks the main system cell unknown when there is no entry, with the hatch of the unknown cells', async () => {
    respondWith(() => Promise.resolve(KNOWN_MINING_STATS), () => Promise.resolve([]))

    const wrapper = await mountTab()

    expect(card(wrapper, en.ledger.mining.mainSystem).attributes('data-unknown')).toBe('true')
  })

  it('does not mark the main system cell unknown when an entry gives it', async () => {
    respondWith(() => Promise.resolve(KNOWN_MINING_STATS), () => Promise.resolve([JITA_ENTRY]))

    const wrapper = await mountTab()

    expect(card(wrapper, en.ledger.mining.mainSystem).attributes('data-unknown')).toBeUndefined()
  })
})
