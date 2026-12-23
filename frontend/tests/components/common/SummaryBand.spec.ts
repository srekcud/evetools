import { mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import { createMemoryHistory, createRouter } from 'vue-router'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import SummaryBand from '@/components/common/SummaryBand.vue'
import type { SummaryBandCell } from '@/components/common/summaryBand'

const GROUP_LABEL = 'Assets summary'
const WALLET_AMOUNT = 1_500_000
const LOSS_AMOUNT = -250_000
const JOB_COUNT = 42
const MISSING_PRICES = 2
const TOKEN_EXPIRED_REASON = 'Token expired'

const WALLET_TEXT = '1.50 M'

function cell(overrides: Partial<SummaryBandCell> & { key: string }): SummaryBandCell {
  return { label: `Label ${overrides.key}`, value: WALLET_AMOUNT, ...overrides }
}

function mountBand(cells: SummaryBandCell[], locale: 'en' | 'fr' = 'en') {
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/assets', component: { template: '<div />' } }] })
  return mount(SummaryBand, { props: { cells, label: GROUP_LABEL }, global: { plugins: [i18n, router] } })
}

describe('SummaryBand', () => {
  it('renders one adjacent cell per entry, in order, with label, value and note, inside a labelled group', () => {
    const wrapper = mountBand([
      cell({ key: 'wallet', label: 'Wallet', note: 'All characters' }),
      cell({ key: 'jobs', label: 'Jobs', value: JOB_COUNT, unit: 'count', note: 'Running now' }),
    ])

    const group = wrapper.get('[role="group"]')
    expect(group.attributes('aria-label')).toBe(GROUP_LABEL)
    const cells = wrapper.findAll('[data-testid^="summary-band-cell-"]')
    expect(cells.map(item => item.attributes('data-testid'))).toEqual(['summary-band-cell-wallet', 'summary-band-cell-jobs'])
    expect(cells[0].text()).toContain('Wallet')
    expect(cells[0].text()).toContain('All characters')
    expect(cells[1].text()).toContain('Running now')
  })

  it('formats an amount as ISK and a count as a plain number', () => {
    const wrapper = mountBand([
      cell({ key: 'wallet', value: WALLET_AMOUNT }),
      cell({ key: 'jobs', value: JOB_COUNT, unit: 'count' }),
    ])

    expect(wrapper.get('[data-testid="summary-band-cell-wallet"] [data-testid="summary-band-value"]').text()).toBe(WALLET_TEXT)
    expect(wrapper.get('[data-testid="summary-band-cell-jobs"] [data-testid="summary-band-value"]').text()).toBe('42')
  })

  it('shows a known zero as a value, never as unknown', () => {
    const wrapper = mountBand([cell({ key: 'jobs', value: 0, unit: 'count' })])

    const jobs = wrapper.get('[data-testid="summary-band-cell-jobs"]')
    expect(jobs.attributes('data-unknown')).toBeUndefined()
    expect(jobs.get('[data-testid="summary-band-value"]').text()).toBe('0')
  })

  it.each([
    ['en', 'Unknown value'],
    ['fr', 'Valeur inconnue'],
  ] as const)('shows an unknown cell with the unknown mark and a hatched background (%s)', (locale, label) => {
    const wrapper = mountBand([cell({ key: 'wallet', value: null })], locale)

    const unknown = wrapper.get('[data-testid="summary-band-cell-wallet"]')
    expect(unknown.attributes('data-unknown')).toBe('true')
    expect(unknown.classes().join(' ')).toContain('repeating-linear-gradient')
    expect(unknown.get('[aria-hidden="true"]').text()).toBe('?')
    expect(unknown.get('.sr-only').text()).toBe(label)
    expect(unknown.get('[data-testid="summary-band-value"]').text()).not.toMatch(/[0-9]/)
  })

  it('passes the unknown reason to the unknown mark', () => {
    const wrapper = mountBand([cell({ key: 'wallet', value: null, unknownReason: TOKEN_EXPIRED_REASON })])

    expect(wrapper.get('[data-testid="summary-band-cell-wallet"] [title]').attributes('title')).toBe(TOKEN_EXPIRED_REASON)
    expect(wrapper.get('.sr-only').text()).toBe(`Unknown value: ${TOKEN_EXPIRED_REASON}`)
  })

  it('shows the loading skeleton for a loading cell', () => {
    const wrapper = mountBand([cell({ key: 'wallet', value: null, loading: true })])

    expect(wrapper.find('[data-testid="summary-band-cell-wallet"] [aria-busy="true"]').exists()).toBe(true)
    expect(wrapper.find('.sr-only').exists()).toBe(false)
  })

  it.each([
    ['en', '1.50 M', `partial: ${MISSING_PRICES} without value`],
    ['fr', '1,50 M', `partiel : ${MISSING_PRICES} sans valeur`],
  ] as const)('writes the partial sum inside the value itself, not in the note (%s)', (locale, amountText, partialText) => {
    const wrapper = mountBand([cell({ key: 'wallet', missingCount: MISSING_PRICES, note: 'All characters' })], locale)

    const wallet = wrapper.get('[data-testid="summary-band-cell-wallet"]')
    const value = wallet.get('[data-testid="summary-band-value"]')
    expect(value.text()).toContain(amountText)
    expect(value.text()).toContain(partialText)
    expect(wallet.text().split(partialText)).toHaveLength(2)
  })

  it('does not mention a partial sum when nothing is missing', () => {
    const wrapper = mountBand([cell({ key: 'wallet', missingCount: 0 })])

    expect(wrapper.text()).not.toContain('partial')
  })

  it('keeps an unknown cell unknown even when a missing count is given', () => {
    const wrapper = mountBand([cell({ key: 'wallet', value: null, missingCount: MISSING_PRICES })])

    expect(wrapper.text()).not.toContain('partial')
    expect(wrapper.get('[data-testid="summary-band-cell-wallet"]').attributes('data-unknown')).toBe('true')
  })

  it('renders a cell with a destination as a link', async () => {
    const wrapper = mountBand([cell({ key: 'wallet', to: '/assets' })])
    await wrapper.vm.$nextTick()

    const link = wrapper.get('[data-testid="summary-band-cell-wallet"]')
    expect(link.element.tagName).toBe('A')
    expect(link.attributes('href')).toBe('/assets')
  })

  it('renders a pressable cell as a filter button that reports its pressed state and emits its key', async () => {
    const wrapper = mountBand([
      cell({ key: 'running', pressed: true }),
      cell({ key: 'done', pressed: false }),
    ])

    const running = wrapper.get('[data-testid="summary-band-cell-running"]')
    const done = wrapper.get('[data-testid="summary-band-cell-done"]')
    expect(running.element.tagName).toBe('BUTTON')
    expect(running.attributes('type')).toBe('button')
    expect(running.attributes('aria-pressed')).toBe('true')
    expect(done.attributes('aria-pressed')).toBe('false')

    await done.trigger('click')

    expect(wrapper.emitted('select')).toEqual([['done']])
  })

  it('keeps a plain cell neither a link nor a button', async () => {
    const wrapper = mountBand([cell({ key: 'wallet' })])

    const plain = wrapper.get('[data-testid="summary-band-cell-wallet"]')
    expect(plain.element.tagName).toBe('DIV')
    expect(plain.attributes('aria-pressed')).toBeUndefined()
    await plain.trigger('click')
    expect(wrapper.emitted('select')).toBeUndefined()
  })

  it('uses the HUD style: square corners, thin border, no shadow, no animation', () => {
    const wrapper = mountBand([cell({ key: 'wallet' }), cell({ key: 'running', pressed: false })])

    const classes = [wrapper.get('[role="group"]'), ...wrapper.findAll('[data-testid^="summary-band-cell-"]')]
      .flatMap(item => item.classes())
    expect(wrapper.get('[role="group"]').classes()).toContain('rounded-sm')
    expect(wrapper.get('[role="group"]').classes()).toContain('border')
    expect(classes.filter(name => /shadow|animate-|transition|rounded-(md|lg|xl|2xl|3xl|full)/.test(name))).toEqual([])
  })

  it('keeps labels and notes at an AA contrast on the dark background', () => {
    const wrapper = mountBand([cell({ key: 'wallet', note: 'All characters' })])

    const texts = wrapper.get('[data-testid="summary-band-cell-wallet"]').findAll('div').map(item => item.classes().join(' '))
    expect(texts.join(' ')).not.toMatch(/text-slate-(500|600|700)/)
    expect(wrapper.get('[data-testid="summary-band-label"]').classes().join(' ')).toMatch(/text-slate-(300|400)/)
    expect(wrapper.get('[data-testid="summary-band-note"]').classes().join(' ')).toMatch(/text-slate-(300|400)/)
  })

  it('colours a loss in red and a gain in green when the cell is signed', () => {
    const wrapper = mountBand([
      cell({ key: 'loss', value: LOSS_AMOUNT, tone: 'signed' }),
      cell({ key: 'gain', value: WALLET_AMOUNT, tone: 'signed' }),
      cell({ key: 'plain', value: LOSS_AMOUNT }),
    ])

    const valueClasses = (key: string) =>
      wrapper.get(`[data-testid="summary-band-cell-${key}"] [data-testid="summary-band-value"]`).classes().join(' ')
    expect(valueClasses('loss')).toContain('text-red-')
    expect(valueClasses('gain')).toContain('text-emerald-')
    expect(valueClasses('plain')).not.toMatch(/text-(red|emerald)-/)
  })

  it('marks an estimate with a dashed underline and a data attribute', () => {
    const wrapper = mountBand([cell({ key: 'wallet', estimate: true }), cell({ key: 'jobs' })])

    const estimate = wrapper.get('[data-testid="summary-band-cell-wallet"]')
    expect(estimate.attributes('data-estimate')).toBe('true')
    expect(estimate.get('[data-testid="summary-band-value"]').classes().join(' ')).toContain('border-dashed')
    expect(wrapper.get('[data-testid="summary-band-cell-jobs"]').attributes('data-estimate')).toBeUndefined()
  })
})
