import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import MiningFigureBand from '@/components/mining-module/MiningFigureBand.vue'
import type { MiningFigureCell } from '@/components/mining-module/miningFigureBand'

const LONG_SYSTEM_NAME = 'Aldranette-Valdemar de la Ceinture Extérieure des Anomalies Spodumain'

function mountBand(cells: MiningFigureCell[], testIdPrefix?: string) {
  return mount(MiningFigureBand, {
    props: { label: 'Mining activity', cells, testIdPrefix },
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] },
  })
}

function cellOf(wrapper: ReturnType<typeof mountBand>, key: string, prefix = 'figure-band') {
  const cell = wrapper.find(`[data-testid="${prefix}-cell-${key}"]`)
  expect(cell.exists(), `${prefix}-cell-${key}`).toBe(true)
  return cell
}

enableAutoUnmount(afterEach)

describe('MiningFigureBand', () => {
  it('groups the figures under an accessible name, each with its label, value and note', () => {
    const wrapper = mountBand([
      { key: 'volume', label: 'Mined volume', text: '16,500', note: 'units' },
      { key: 'days', label: 'Active days', text: '2' },
    ])

    const group = wrapper.get('[role="group"]')
    const volume = cellOf(wrapper, 'volume')
    expect({
      name: group.attributes('aria-label'),
      cells: wrapper.findAll('[data-testid^="figure-band-cell-"]').length,
      volume: [
        volume.get('[data-testid="figure-band-label"]').text(),
        volume.get('[data-testid="figure-band-value"]').text(),
        volume.get('[data-testid="figure-band-note"]').text(),
      ],
      noNoteWithoutOne: cellOf(wrapper, 'days').find('[data-testid="figure-band-note"]').exists(),
    }).toEqual({
      name: 'Mining activity',
      cells: 2,
      volume: ['Mined volume', '16,500', 'units'],
      noNoteWithoutOne: false,
    })
  })

  it('shows an absent value as unknown, never as a dash or a zero', () => {
    const wrapper = mountBand([{ key: 'system', label: 'Main system', text: null }])

    const cell = cellOf(wrapper, 'system')
    expect({
      unknownMark: cell.attributes('data-unknown'),
      value: cell.get('[data-testid="figure-band-value"]').text(),
    }).toEqual({ unknownMark: 'true', value: '?Unknown value' })
  })

  it('shows an absent note as unknown while the value is known', () => {
    const wrapper = mountBand([{ key: 'system', label: 'Main system', text: 'Jita', note: null }])

    const cell = cellOf(wrapper, 'system')
    expect({
      unknownMark: cell.attributes('data-unknown'),
      note: cell.get('[data-testid="figure-band-note"]').text(),
    }).toEqual({ unknownMark: undefined, note: '?Unknown value' })
  })

  it('shows a busy skeleton instead of a value while loading, without marking the cell unknown', () => {
    const wrapper = mountBand([{ key: 'perDay', label: 'ISK / active day', text: null, loading: true }])

    const cell = cellOf(wrapper, 'perDay')
    expect({
      busy: cell.find('[aria-busy="true"]').exists(),
      unknownMark: cell.attributes('data-unknown'),
      digits: /\d/.test(cell.get('[data-testid="figure-band-value"]').text()),
    }).toEqual({ busy: true, unknownMark: undefined, digits: false })
  })

  it('keeps a long value readable: wrapped, not truncated, with the full text as tooltip', () => {
    const wrapper = mountBand([{ key: 'system', label: 'Main system', text: LONG_SYSTEM_NAME }])

    const value = cellOf(wrapper, 'system').get('[data-testid="figure-band-value"]')
    expect({
      title: value.attributes('title'),
      truncated: value.classes().includes('truncate'),
      wraps: value.classes().includes('[overflow-wrap:anywhere]'),
    }).toEqual({ title: LONG_SYSTEM_NAME, truncated: false, wraps: true })
  })

  it('flags a warning note so that it is not read as a plain remark', () => {
    const wrapper = mountBand([{ key: 'operations', label: 'Operations', text: '3', note: '1 without price', noteTone: 'warning' }])

    expect(cellOf(wrapper, 'operations').get('[data-testid="figure-band-note"]').attributes('data-tone')).toBe('warning')
  })

  it('names the test ids after the prefix given by the caller', () => {
    const wrapper = mountBand([{ key: 'known-value', label: 'Known value', text: '150,000,000' }], 'season')

    expect(cellOf(wrapper, 'known-value', 'season').text()).toContain('150,000,000')
  })
})
