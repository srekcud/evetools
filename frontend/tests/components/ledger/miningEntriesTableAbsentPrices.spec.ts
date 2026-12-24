import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import MiningEntriesTable from '@/components/ledger/MiningEntriesTable.vue'
import type { MiningEntry } from '@/stores/ledger'
import { ASTRAHUS_STRUCTURE_ID, MYSTERY_ORE_TYPE_ID, SCORDITE_TYPE_ID, i18nPlugin, miningEntry } from './miningLedgerHarness'

const UNKNOWN_TEXT = '?Unknown value'
const UNKNOWN_YIELD_REASON = 'Unknown yield: reprocessing profile missing or unreadable'
const ZERO_PATTERN = /^0([.,]0+)?$/

const UNPRICED_ORE = miningEntry({ id: 'unpriced', typeId: MYSTERY_ORE_TYPE_ID, typeName: 'Mystery Ore', quantity: 3_150, usage: 'industry' })
const WORTHLESS_ORE = miningEntry({ id: 'worthless', typeId: SCORDITE_TYPE_ID, typeName: 'Scordite', quantity: 100, compressedEquivalentPrice: 0, compressedUnitPrice: 0, reprocessValue: 0, reprocessYield: 0.5, structureCompressedEquivalentPrice: 0, structureCompressedUnitPrice: 0, usage: 'sold' })

function mountTable(entries: MiningEntry[]) {
  setActivePinia(createPinia())
  return mount(MiningEntriesTable, {
    props: { entries, selectedStructureId: ASTRAHUS_STRUCTURE_ID, selectedStructureName: 'Astrahus' },
    global: { plugins: [i18nPlugin()] },
  })
}

function cell(wrapper: ReturnType<typeof mountTable>, rowIndex: number, header: string) {
  const headers = wrapper.findAll('thead th').map(th => th.text())
  const columnIndex = headers.findIndex(text => text.startsWith(header))
  if (columnIndex === -1) throw new Error(`No column ${header}`)
  return wrapper.findAll('tbody tr')[rowIndex].findAll('td')[columnIndex]
}

enableAutoUnmount(afterEach)

describe('MiningEntriesTable absent prices', () => {
  it('shows the compressed price as unknown when the entry has none', () => {
    const wrapper = mountTable([UNPRICED_ORE])

    expect(cell(wrapper, 0, 'Compressed').text()).toBe(UNKNOWN_TEXT)
  })

  it('shows the reprocess value as unknown with the unknown yield as reason when the yield is unknown', () => {
    const wrapper = mountTable([UNPRICED_ORE])

    const reprocess = cell(wrapper, 0, 'Reprocessed')
    expect(reprocess.text()).toContain('?')
    expect(reprocess.get('[title]').attributes('title')).toBe(UNKNOWN_YIELD_REASON)
  })

  it('shows the structure price as unknown when neither a compressed nor a raw price exists', () => {
    const wrapper = mountTable([UNPRICED_ORE])

    expect(cell(wrapper, 0, 'Structure').text()).toBe(UNKNOWN_TEXT)
  })

  it('shows an explicit zero, not unknown, for prices that are really zero', () => {
    const wrapper = mountTable([WORTHLESS_ORE])

    expect(cell(wrapper, 0, 'Compressed').text()).toMatch(ZERO_PATTERN)
    expect(cell(wrapper, 0, 'Reprocessed').text()).toMatch(ZERO_PATTERN)
    expect(cell(wrapper, 0, 'Structure').text()).toMatch(ZERO_PATTERN)
  })
})
