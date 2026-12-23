import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import LedgerPeriodSelector from '@/components/ledger/LedgerPeriodSelector.vue'

const OPTIONS = [
  { value: 7, label: '7 days' },
  { value: 30, label: '30 days' },
]
const YEAR_TO_DATE_DAYS = 120
const ALL_DAYS = 400

function mountSelector(selectedDays: number, allDays: number | null = ALL_DAYS) {
  return mount(LedgerPeriodSelector, {
    props: { modelValue: selectedDays, options: OPTIONS, ytdDays: YEAR_TO_DATE_DAYS, allDays },
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })] },
  })
}

function pressedByLabel(wrapper: ReturnType<typeof mountSelector>): Record<string, string | undefined> {
  return Object.fromEntries(wrapper.findAll('button').map(button => [button.text(), button.attributes('aria-pressed')]))
}

enableAutoUnmount(afterEach)

describe('LedgerPeriodSelector pressed state', () => {
  it('announces only the selected preset as pressed', () => {
    expect(pressedByLabel(mountSelector(30))).toEqual({ '7 days': 'false', '30 days': 'true', YTD: 'false', All: 'false' })
  })

  it('announces YTD as pressed when the selected days are the days since January', () => {
    expect(pressedByLabel(mountSelector(YEAR_TO_DATE_DAYS))).toEqual({ '7 days': 'false', '30 days': 'false', YTD: 'true', All: 'false' })
  })

  it('announces All as pressed when the selected days cover the whole history', () => {
    expect(pressedByLabel(mountSelector(ALL_DAYS))).toEqual({ '7 days': 'false', '30 days': 'false', YTD: 'false', All: 'true' })
  })

  it('offers no All button without a known oldest entry', () => {
    expect(Object.keys(pressedByLabel(mountSelector(30, null)))).toEqual(['7 days', '30 days', 'YTD'])
  })
})
