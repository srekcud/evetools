import { enableAutoUnmount, mount, RouterLinkStub } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import MiningEntriesTable from '@/components/ledger/MiningEntriesTable.vue'
import { apiRequest } from '@/services/api'
import type { MiningEntry } from '@/stores/ledger'
import {
  ASTRAHUS_STRUCTURE_ID,
  VELDSPAR_TYPE_ID,
  i18nPlugin,
  miningEntry,
  mountTab,
  respondWith,
} from './miningLedgerHarness'
import { PERIMETER_PROFILE, PERIMETER_STRUCTURE_NAME, VALUATION_PROFILE_PATH } from './miningValuationProfileHarness'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const ASTRAHUS_NAME = 'Perimeter - Astrahus of the Miners'
const VELDSPAR_ENTRY = miningEntry({ id: 'veldspar', typeId: VELDSPAR_TYPE_ID, typeName: 'Veldspar', quantity: 3_000, structureCompressedUnitPrice: 1_100, structureCompressedEquivalentPrice: 1_100, unitValue: 900, usage: 'sold' })

function mountTable(entries: MiningEntry[], selectedStructureId: number | null, selectedStructureName: string) {
  setActivePinia(createPinia())
  return mount(MiningEntriesTable, {
    props: { entries, selectedStructureId, selectedStructureName },
    global: { plugins: [i18nPlugin()], stubs: { RouterLink: RouterLinkStub } },
  })
}

enableAutoUnmount(afterEach)

describe('MiningEntriesTable structure column header', () => {
  it('names the structure that prices the column and links to the Ore value setting', () => {
    const wrapper = mountTable([VELDSPAR_ENTRY], ASTRAHUS_STRUCTURE_ID, ASTRAHUS_NAME)

    const header = wrapper.get('th[data-column="structure"]')
    const link = header.findComponent(RouterLinkStub)

    expect({
      text: header.text(),
      fullNameTitle: header.find(`[title="${ASTRAHUS_NAME}"]`).exists(),
      target: link.props('to'),
      linkText: link.text(),
    }).toEqual({
      text: `Structure${ASTRAHUS_NAME}change`,
      fullNameTitle: true,
      target: { name: 'mining-ore-value' },
      linkText: 'change',
    })
  })

  it('falls back to the structure id when the profile holds no name', () => {
    const wrapper = mountTable([VELDSPAR_ENTRY], ASTRAHUS_STRUCTURE_ID, '')

    expect(wrapper.get('th[data-column="structure"]').text()).toContain(`#${ASTRAHUS_STRUCTURE_ID}`)
  })

  it('shows neither the column nor the link when no structure is selected', () => {
    const wrapper = mountTable([VELDSPAR_ENTRY], null, '')

    expect({
      column: wrapper.find('th[data-column="structure"]').exists(),
      link: wrapper.findComponent(RouterLinkStub).exists(),
    }).toEqual({ column: false, link: false })
  })
})

describe('MiningTab structure column header', () => {
  it('reads the structure name from the valuation profile', async () => {
    respondWith(
      async () => ({ period: { from: '2026-09-22', to: '2026-10-22', days: 30 }, totals: { totalValue: null, totalQuantity: 0 }, byUsage: {}, iskPerDay: null, missingPriceTypeIds: [] }),
      async () => [VELDSPAR_ENTRY],
    )
    const base = vi.mocked(apiRequest).getMockImplementation()
    vi.mocked(apiRequest).mockImplementation((endpoint: string, options?: RequestInit) =>
      endpoint === VALUATION_PROFILE_PATH ? (Promise.resolve(PERIMETER_PROFILE) as never) : (base?.(endpoint, options) as never),
    )

    const wrapper = await mountTab()

    expect(wrapper.get('th[data-column="structure"]').text()).toContain(PERIMETER_STRUCTURE_NAME)
  })
})
