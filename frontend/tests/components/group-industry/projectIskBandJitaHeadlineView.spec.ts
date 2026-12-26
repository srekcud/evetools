import { mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProjectIskBand from '@/components/group-industry/ProjectIskBand.vue'
import type { IskBandCell } from '@/components/group-industry/projectIskBand'

const EXPECTED_ON_JITA: IskBandCell = {
  key: 'expected',
  amount: 19_330_000_000,
  estimate: true,
  provisional: false,
  market: null,
  unsoldProductCount: 0,
  pendingStockLineCount: 0,
  slowSale: { structureDays: 449.2, jitaDays: 11.4, jitaNetRevenue: 19_330_000_000 },
  jitaHeadline: { structureName: 'Sell structure', structureNetRevenue: 19_880_000_000, structureDays: 449.2, jitaDays: 11.4 },
}

function mountCell(cell: IskBandCell, locale: 'en' | 'fr' = 'en') {
  return mount(ProjectIskBand, {
    props: { band: { cells: [cell] } },
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })] },
  })
}

describe('ProjectIskBand with Jita as the headline', () => {
  it('names Jita in the note and says why, with the delay of Jita', () => {
    const wrapper = mountCell(EXPECTED_ON_JITA)

    expect(wrapper.get('[data-testid="isk-band-expected"]').text()).toContain('net of fees, Jita')
    const lines = wrapper.findAll('[data-testid="isk-band-slow-sale"]').map(line => line.text())
    expect(lines[0]).toBe('Jita used, the sell structure is too slow · about 12 days to sell')
  })

  it('shows the sell structure as the alternative with its amount and its delay', () => {
    const lines = mountCell(EXPECTED_ON_JITA).findAll('[data-testid="isk-band-slow-sale"]').map(line => line.text())

    expect(lines).toHaveLength(2)
    expect(lines[1]).toMatch(/^Sell structure: .*19\.88.* in about 450 days$/)
  })

  it('says unknown when the alternative amount is unknown', () => {
    const cell: IskBandCell = { ...EXPECTED_ON_JITA, jitaHeadline: { structureName: 'Sell structure', structureNetRevenue: null, structureDays: 450, jitaDays: 12 } }

    const lines = mountCell(cell).findAll('[data-testid="isk-band-slow-sale"]').map(line => line.text())

    expect(lines[1]).toBe('Sell structure: unknown in about 450 days')
  })

  it('words the lines in French', () => {
    const lines = mountCell(EXPECTED_ON_JITA, 'fr').findAll('[data-testid="isk-band-slow-sale"]').map(line => line.text())

    expect(lines[0]).toContain('Jita retenu')
    expect(lines[1]).toContain('Sell structure')
    expect(lines[1]).toContain('450')
  })

  it('keeps the warning of a slow sale that does not switch', () => {
    const cell: IskBandCell = { ...EXPECTED_ON_JITA, amount: 19_880_000_000, market: 'Sell structure', jitaHeadline: undefined }

    const wrapper = mountCell(cell)

    expect(wrapper.findAll('[data-testid="isk-band-slow-sale"]')).toHaveLength(1)
    expect(wrapper.get('[data-testid="isk-band-slow-sale"]').text()).toContain('Takes about 450 days to sell here')
  })
})
