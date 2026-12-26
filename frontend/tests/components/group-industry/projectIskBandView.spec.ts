import { mount, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProjectIskBand from '@/components/group-industry/ProjectIskBand.vue'
import type { IskBand, IskBandCell } from '@/components/group-industry/projectIskBand'

function cell(fields: Partial<IskBandCell> & Pick<IskBandCell, 'key'>): IskBandCell {
  return { amount: 1_500_000, estimate: false, provisional: false, market: null, unsoldProductCount: 0, pendingStockLineCount: 0, slowSale: null, ...fields }
}

function mountBand(cells: IskBandCell[], locale: 'en' | 'fr' = 'en'): VueWrapper {
  const band: IskBand = { cells }
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  return mount(ProjectIskBand, { props: { band }, global: { plugins: [i18n] } })
}

function cellOf(wrapper: VueWrapper, key: string) {
  return wrapper.get(`[data-testid="isk-band-${key}"]`)
}

function text(wrapper: VueWrapper, key: string): string {
  return cellOf(wrapper, key).text().replace(/\s/g, ' ')
}

describe('project ISK band view', () => {
  it('renders one cell per figure of the band in order', () => {
    const wrapper = mountBand([cell({ key: 'committed' }), cell({ key: 'onSite' }), cell({ key: 'expected', estimate: true }), cell({ key: 'profit', estimate: true })])

    expect(wrapper.findAll('[data-testid^="isk-band-"]:not([data-testid="isk-band-value"])').map(element => element.attributes('data-testid'))).toEqual([
      'isk-band-committed',
      'isk-band-onSite',
      'isk-band-expected',
      'isk-band-profit',
    ])
  })

  it('labels the figures in English', () => {
    const wrapper = mountBand([cell({ key: 'committed' }), cell({ key: 'onSite' }), cell({ key: 'expected', estimate: true }), cell({ key: 'profit', estimate: true })])

    expect(text(wrapper, 'committed')).toContain('Committed')
    expect(text(wrapper, 'onSite')).toContain('On site')
    expect(text(wrapper, 'expected')).toContain('Expected sales')
    expect(text(wrapper, 'profit')).toContain('Estimated profit')
  })

  it('labels the figures in French', () => {
    const wrapper = mountBand([cell({ key: 'committed' }), cell({ key: 'onSite' }), cell({ key: 'cashed' }), cell({ key: 'profit' })], 'fr')

    expect(text(wrapper, 'committed')).toContain('Engagé')
    expect(text(wrapper, 'onSite')).toContain('Sur place')
    expect(text(wrapper, 'cashed')).toContain('Encaissé')
    expect(text(wrapper, 'profit')).toContain('Profit')
    expect(text(wrapper, 'profit')).not.toContain('estimé')
  })

  it('formats a known amount as ISK', () => {
    const wrapper = mountBand([cell({ key: 'committed', amount: 1_500_000 })])

    expect(text(wrapper, 'committed')).toContain('1.50 M')
  })

  it('marks an estimate as dashed and a known figure as solid', () => {
    const wrapper = mountBand([cell({ key: 'expected', estimate: true }), cell({ key: 'committed' })])

    expect(cellOf(wrapper, 'expected').attributes('data-estimate')).toBe('true')
    expect(cellOf(wrapper, 'expected').find('[data-testid="isk-band-value"]').classes()).toContain('border-dashed')
    expect(cellOf(wrapper, 'committed').attributes('data-estimate')).toBeUndefined()
    expect(cellOf(wrapper, 'committed').find('[data-testid="isk-band-value"]').classes()).not.toContain('border-dashed')
  })

  it('hatches an unknown figure and shows a dash instead of a number', () => {
    const wrapper = mountBand([cell({ key: 'onSite', amount: null })])

    expect(cellOf(wrapper, 'onSite').attributes('data-unknown')).toBe('true')
    expect(text(wrapper, 'onSite')).toContain('—')
    expect(text(wrapper, 'onSite')).not.toContain('---')
  })

  it('does not hatch a known zero', () => {
    const wrapper = mountBand([cell({ key: 'onSite', amount: 0 })])

    expect(cellOf(wrapper, 'onSite').attributes('data-unknown')).toBeUndefined()
  })

  it('colours a known profit green and a known loss red', () => {
    const profit = mountBand([cell({ key: 'profit', amount: 2_000_000 })])
    const loss = mountBand([cell({ key: 'profit', amount: -2_000_000 })])

    expect(cellOf(profit, 'profit').find('[data-testid="isk-band-value"]').classes()).toContain('text-emerald-400')
    expect(cellOf(loss, 'profit').find('[data-testid="isk-band-value"]').classes()).toContain('text-red-400')
  })

  it('labels a provisional profit', () => {
    const wrapper = mountBand([cell({ key: 'profit', estimate: true, provisional: true })])

    expect(text(wrapper, 'profit')).toContain('Provisional profit')
  })

  it('names the market of an expected figure and counts unsold products beside the cashed one', () => {
    const wrapper = mountBand([cell({ key: 'expected', estimate: true, market: 'Perimeter - Tranquility Trade Hub' }), cell({ key: 'cashed', unsoldProductCount: 2 })])

    expect(text(wrapper, 'expected')).toContain('Perimeter - Tranquility Trade Hub')
    expect(text(wrapper, 'cashed')).toContain('2')
  })

  it('notes the unclaimed stock lines beside the committed and the profit figures in English with the plural form', () => {
    const one = mountBand([cell({ key: 'committed', estimate: true, pendingStockLineCount: 1 }), cell({ key: 'profit', estimate: true, pendingStockLineCount: 1 })])
    const many = mountBand([cell({ key: 'committed', estimate: true, pendingStockLineCount: 76 }), cell({ key: 'profit', estimate: true, pendingStockLineCount: 76 })])

    expect(text(one, 'committed')).toContain('+ 1 stock line not yet claimed')
    expect(text(one, 'profit')).toContain('before 1 unclaimed stock line')
    expect(text(many, 'committed')).toContain('+ 76 stock lines not yet claimed')
    expect(text(many, 'profit')).toContain('before 76 unclaimed stock lines')
  })

  it('notes the unclaimed stock lines in French and keeps the provisional note of the profit first', () => {
    const wrapper = mountBand([cell({ key: 'committed', estimate: true, pendingStockLineCount: 2 }), cell({ key: 'profit', estimate: true, provisional: true, pendingStockLineCount: 2 })], 'fr')

    expect(text(wrapper, 'committed')).toContain('+ 2 lignes de stock non réclamées')
    expect(text(wrapper, 'profit')).toContain('vendu jusqu')
    expect(text(wrapper, 'profit')).not.toContain('avant 2 lignes')
  })

  it('shows the usual notes when no stock line is unclaimed', () => {
    const wrapper = mountBand([cell({ key: 'committed' }), cell({ key: 'profit', estimate: true })])

    expect(text(wrapper, 'committed')).toContain('purchases, stock taken, installations')
    expect(text(wrapper, 'profit')).toContain('from the sell forecast')
  })

  describe('slow sale', () => {
    const slowSale = { structureDays: 450, jitaDays: 11, jitaNetRevenue: 19_330_000_000 }

    function slowLine(wrapper: VueWrapper) {
      return cellOf(wrapper, 'expected').find('[data-testid="isk-band-slow-sale"]')
    }

    it('shows an amber line inside the expected cell with the days and the Jita alternative in English', () => {
      const wrapper = mountBand([cell({ key: 'expected', estimate: true, slowSale })])

      expect(slowLine(wrapper).exists()).toBe(true)
      expect(slowLine(wrapper).classes()).toContain('text-amber-400')
      const line = slowLine(wrapper).text().replace(/\s/g, ' ')
      expect(line).toContain('Takes about 450 days to sell here')
      expect(line).toContain('Jita: 19.33 B in about 11 days')
    })

    it('shows the warning in French', () => {
      const wrapper = mountBand([cell({ key: 'expected', estimate: true, slowSale })], 'fr')

      const line = slowLine(wrapper).text().replace(/\s/g, ' ')
      expect(line).toContain('Environ 450 jours pour vendre ici')
      expect(line).toContain('Jita')
      expect(line).toContain('en environ 11 jours')
    })

    it('rounds the days up to the next whole day', () => {
      const wrapper = mountBand([cell({ key: 'expected', estimate: true, slowSale: { structureDays: 450.2, jitaDays: 10.1, jitaNetRevenue: 19_330_000_000 } })])

      const line = slowLine(wrapper).text()
      expect(line).toContain('451 days')
      expect(line).toContain('in about 11 days')
    })

    it('names no delay for Jita when none is known', () => {
      const wrapper = mountBand([cell({ key: 'expected', estimate: true, slowSale: { structureDays: 450, jitaDays: null, jitaNetRevenue: 19_330_000_000 } })])

      const line = slowLine(wrapper).text().replace(/\s/g, ' ')
      expect(line).toContain('Jita: 19.33 B')
      expect(line).not.toContain('in about')
    })

    it('shows the first sentence only when the Jita net revenue is unknown', () => {
      const wrapper = mountBand([cell({ key: 'expected', estimate: true, slowSale: { structureDays: 450, jitaDays: 11, jitaNetRevenue: null } })])

      const line = slowLine(wrapper).text()
      expect(line).toContain('Takes about 450 days to sell here')
      expect(line).not.toContain('Jita')
    })

    it('shows no line when the cell has no slow sale', () => {
      const wrapper = mountBand([cell({ key: 'committed' }), cell({ key: 'expected', estimate: true })])

      expect(wrapper.find('[data-testid="isk-band-slow-sale"]').exists()).toBe(false)
    })
  })
})
