import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import MiningEntriesTable from '@/components/ledger/MiningEntriesTable.vue'
import type { MiningEntry } from '@/stores/ledger'
import { expectNoneOf, type TestLocale } from '../../localeTexts'
import { ASTRAHUS_STRUCTURE_ID, SCORDITE_TYPE_ID, VELDSPAR_TYPE_ID, miningEntry } from './miningLedgerHarness'

const PRICED_VELDSPAR = miningEntry({
  id: 'priced-veldspar',
  typeId: VELDSPAR_TYPE_ID,
  typeName: 'Veldspar',
  quantity: 3_000,
  compressedTypeName: 'Compressed Veldspar',
  compressedUnitPrice: 1_100,
  compressedEquivalentPrice: 11,
  structureCompressedUnitPrice: 1_300,
  structureCompressedEquivalentPrice: 13,
  reprocessValue: 13.32,
  reprocessYield: 0.7236,
  unitValue: 11,
  usage: 'sold',
})
const UNKNOWN_YIELD_SCORDITE = miningEntry({ id: 'unknown-yield-scordite', typeId: SCORDITE_TYPE_ID, typeName: 'Scordite', quantity: 6_400, usage: 'industry' })

const ENTRIES_PER_PAGE = 20
const MANY_ENTRIES: MiningEntry[] = Array.from({ length: ENTRIES_PER_PAGE + 1 }, (_, index) => miningEntry({ id: `veldspar-${index}`, quantity: 100 + index }))

function mountTable(locale: TestLocale, entries: MiningEntry[]) {
  setActivePinia(createPinia())
  return mount(MiningEntriesTable, {
    props: { entries, selectedStructureId: ASTRAHUS_STRUCTURE_ID, selectedStructureName: 'Astrahus' },
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })], stubs: { RouterLink: true } },
  })
}

function titlesOf(wrapper: ReturnType<typeof mountTable>): string {
  return wrapper.findAll('[title]').map(element => element.attributes('title')).join(' | ')
}

enableAutoUnmount(afterEach)

describe('MiningEntriesTable in french', () => {
  it('names the compressed and reprocessed columns with their accents and drops the unaccented english and french shortcuts', () => {
    const wrapper = mountTable('fr', [PRICED_VELDSPAR, UNKNOWN_YIELD_SCORDITE])

    const headers = wrapper.findAll('thead th').map(header => header.text()).join(' | ')
    const titles = titlesOf(wrapper)

    expect(headers).toMatch(/Comprimé/)
    expect(headers).toMatch(/Retraité/)
    expectNoneOf(headers, ['Compress', 'Reproc.'])
    expectNoneOf(titles, ['equivalent compresse', 'Valeur reprocess par unite', 'yield)', 'Compresse:', 'divise par'])
  })
})

describe('MiningEntriesTable in english', () => {
  it('shows no french word in the headers, the tooltips and the page range', () => {
    const wrapper = mountTable('en', [PRICED_VELDSPAR, UNKNOWN_YIELD_SCORDITE, ...MANY_ENTRIES])

    const headers = wrapper.findAll('thead th').map(header => header.text()).join(' | ')
    const titles = titlesOf(wrapper)

    expect(headers).toMatch(/Compressed/)
    expect(headers).toMatch(/Reprocess/)
    expectNoneOf(headers, ['Reproc.'])
    expectNoneOf(titles, ['equivalent compresse', 'Valeur reprocess par unite', 'Rendement inconnu', 'Compresse:', 'divise par'])
    expectNoneOf(wrapper.text(), [' sur '])
  })
})
