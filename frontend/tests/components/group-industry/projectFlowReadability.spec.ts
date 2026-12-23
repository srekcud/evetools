import { enableAutoUnmount, mount, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProjectFlowCard from '@/components/group-industry/ProjectFlowCard.vue'
import ProjectFlowGrid from '@/components/group-industry/ProjectFlowGrid.vue'
import type { FlowCard, FlowGrid } from '@/components/group-industry/projectFlow'
import { detailTabOfFlowColumn } from '@/views/GroupIndustry/projectDetailTabs'
import { TEST_LOCALES, type TestLocale } from '../../localeTexts'
import { flowCard, flowGrid, flowRow } from './projectFlowFixtures'

const THREE_HOURS_MS = 3 * 60 * 60 * 1000
const HEADER_FONT = 'text-[13px]'
const OLD_HEADER_FONT = 'text-[11.5px]'

const COLUMN_SECTIONS = [
  ['toBring', 'bom'],
  ['onSite', 'bom'],
  ['inProduction', 'chain'],
  ['out', 'sales'],
  ['done', 'sales'],
] as const

const CARD_LABELS: Record<TestLocale, { stateInProduction: string; left: string }> = {
  fr: { stateInProduction: 'En fabrication', left: '03:00 restant' },
  en: { stateInProduction: 'In production', left: '03:00 left' },
}

const UNNAMED_TYPE_EN = 'Unnamed type'

enableAutoUnmount(afterEach)

function i18nOf(locale: TestLocale) {
  return createI18n({ legacy: false, locale, messages: { en, fr } })
}

function mountCard(card: FlowCard, locale: TestLocale = 'en'): VueWrapper {
  return mount(ProjectFlowCard, { props: { card }, global: { plugins: [i18nOf(locale)] } })
}

function mountGrid(grid: FlowGrid, locale: TestLocale = 'en'): VueWrapper {
  return mount(ProjectFlowGrid, { props: { grid, personalUse: false }, global: { plugins: [i18nOf(locale)] } })
}

function squashed(text: string): string {
  return text.replace(/[\u00a0\u202f]/g, ' ').replace(/\s+/g, ' ').trim()
}

describe('flow column to section mapping', () => {
  it.each(COLUMN_SECTIONS)('opens the %s column in the %s section', (column, section) => {
    expect(detailTabOfFlowColumn(column)).toBe(section)
  })
})

describe('ProjectFlowGrid column headers', () => {
  const grid = flowGrid([
    flowRow({ key: 'azbel' }, {
      toBring: [flowCard('toBring', { typeName: 'Tritanium' }), flowCard('toBuy', { typeName: 'Pyerite' })],
      onSite: [flowCard('onSite', { typeName: 'Zydrine' })],
    }),
    flowRow({ key: 'raitaru', locationId: 1_040_000_000_002, name: 'Raitaru' }, {
      toBring: [flowCard('toBring', { typeName: 'Mexallon' })],
    }),
  ])

  it.each(TEST_LOCALES)('counts the cards of each column over all rows next to its label in %s', (locale) => {
    const wrapper = mountGrid(grid, locale)

    expect(wrapper.findAll('[data-testid="flow-column-count"]').map(count => squashed(count.text()))).toEqual(['3', '1', '0', '0', '0'])
  })

  it('does not count the expected ghost cards of a column', () => {
    const ghost = flowCard('expected', {
      typeName: 'Zydrine',
      key: 'expected:Zydrine',
      expected: { cardKey: 'onSite:Zydrine', origin: 'out', fromKind: 'station', fromName: 'Raitaru' },
    })
    const wrapper = mountGrid(flowGrid([flowRow({ key: 'azbel' }, { onSite: [flowCard('onSite', { typeName: 'Zydrine' })], toBring: [ghost] })]))

    expect(wrapper.findAll('[data-testid="flow-column-count"]').map(count => squashed(count.text()))).toEqual(['0', '1', '0', '0', '0'])
  })

  it('opens the column in a button that tells which column was clicked', async () => {
    const wrapper = mountGrid(grid)

    const buttons = wrapper.findAll('[data-testid="flow-column-open"]')
    for (const button of buttons) await button.trigger('click')

    expect(buttons.map(button => button.element.tagName)).toEqual(['BUTTON', 'BUTTON', 'BUTTON', 'BUTTON', 'BUTTON'])
    expect(wrapper.emitted('openColumn')).toEqual([['toBring'], ['onSite'], ['inProduction'], ['out'], ['done']])
  })

  it('writes the headers at 13 px, not 11.5 px', () => {
    const wrapper = mountGrid(grid)

    const classes = wrapper.findAll('[data-testid="flow-column-open"]').map(button => button.classes())
    expect(classes).toHaveLength(5)
    expect(classes.every(list => list.includes(HEADER_FONT) && !list.includes(OLD_HEADER_FONT))).toBe(true)
  })

  it('keeps the card selection when the header is used', async () => {
    const wrapper = mountGrid(grid)

    await wrapper.get('[data-testid="flow-column-open"]').trigger('click')

    expect(wrapper.emitted('select')).toBeUndefined()
  })
})

describe('ProjectFlowGrid sticky station column', () => {
  it('keeps the station cell stuck to the left with an opaque background', () => {
    const wrapper = mountGrid(flowGrid([flowRow({ key: 'azbel' }, { onSite: [flowCard('onSite', { typeName: 'Zydrine' })] })]))

    const classes = wrapper.get('[data-testid="flow-row-station"]').classes()
    expect(classes).toEqual(expect.arrayContaining(['sticky', 'left-0', 'bg-slate-900']))
    expect(wrapper.get('[data-testid="flow-row-station"]').text()).toContain('Azbel')
  })
})

describe('ProjectFlowCard announcement', () => {
  it.each(TEST_LOCALES)('announces name, quantity, state and time left in %s', (locale) => {
    const labels = CARD_LABELS[locale]
    const wrapper = mountCard(flowCard('inProduction', { typeName: 'Capital Armor Plates', typeId: 11_540, quantity: 5, remainingMs: THREE_HOURS_MS }), locale)

    expect(wrapper.get('[data-testid="flow-card"]').attributes('aria-label')).toBe(`Capital Armor Plates, 5, ${labels.stateInProduction}, ${labels.left}`)
  })

  it('leaves out the time left when there is none and the quantity when it is unknown', () => {
    const withoutRemaining = mountCard(flowCard('onSite', { typeName: 'Zydrine', quantity: 12_500, remainingMs: null }))
    const withoutQuantity = mountCard(flowCard('onSite', { typeName: 'Zydrine', quantity: null, remainingMs: null }))

    expect(squashed(withoutRemaining.get('[data-testid="flow-card"]').attributes('aria-label') ?? '')).toBe('Zydrine, 12,500, On site')
    expect(withoutQuantity.get('[data-testid="flow-card"]').attributes('aria-label')).toBe('Zydrine, On site')
  })

  it('announces the unnamed type label when the type has no name', () => {
    const wrapper = mountCard(flowCard('onSite', { typeName: null, quantity: 3 }))

    expect(wrapper.get('[data-testid="flow-card"]').attributes('aria-label')).toBe(`${UNNAMED_TYPE_EN}, 3, On site`)
  })
})

describe('ProjectFlowCard consumed look', () => {
  it('shows a consumed card with a dashed border and slate-400 text instead of 50 % opacity', () => {
    const wrapper = mountCard(flowCard('consumed', { typeName: 'Tritanium', typeId: 34 }))

    const card = wrapper.get('[data-testid="flow-card"]')
    expect(card.classes()).toContain('border-dashed')
    expect(card.classes()).not.toContain('opacity-50')
    const name = wrapper.get('.truncate')
    expect(name.classes()).toContain('text-slate-400')
    expect(name.classes()).not.toContain('text-slate-200')
  })

  it('keeps a solid border and the bright name on a card that is not consumed', () => {
    const wrapper = mountCard(flowCard('onSite', { typeName: 'Tritanium', typeId: 34 }))

    expect(wrapper.get('[data-testid="flow-card"]').classes()).not.toContain('border-dashed')
    expect(wrapper.get('.truncate').classes()).toContain('text-slate-200')
  })

  it('keeps the dashed border and 85 % opacity of an expected card', () => {
    const wrapper = mountCard(flowCard('expected', {
      typeName: 'Zydrine',
      key: 'expected:Zydrine',
      expected: { cardKey: 'onSite:Zydrine', origin: 'out', fromKind: 'station', fromName: 'Raitaru' },
    }))

    expect(wrapper.get('[data-testid="flow-card"]').classes()).toEqual(expect.arrayContaining(['border-dashed', 'opacity-85']))
  })
})
