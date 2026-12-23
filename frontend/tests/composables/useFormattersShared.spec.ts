import { createApp } from 'vue'
import { createI18n } from 'vue-i18n'
import { useFormatters, dateFormat, VOLUME_UNIT } from '@/composables/useFormatters'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'

function withFormatters(locale: 'en' | 'fr' = 'en') {
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  let result!: ReturnType<typeof useFormatters>
  const app = createApp({ setup: () => { result = useFormatters(); return () => null } })
  app.use(i18n)
  app.mount(document.createElement('div'))
  return { result, app }
}

afterEach(() => {
  dateFormat.value = 'eu'
})

describe('formatDateTime as EVE time', () => {
  it('shows the UTC moment with the year and the EVE suffix', () => {
    const { result, app } = withFormatters('en')

    expect(result.formatDateTime('2025-06-15T23:30:00+02:00')).toBe('2025-06-15 21:30 EVE')
    app.unmount()
  })

  it('reads the same in French and with the US date format', () => {
    dateFormat.value = 'us'
    const { result, app } = withFormatters('fr')

    expect(result.formatDateTime('2025-01-02T03:04:00Z')).toBe('2025-01-02 03:04 EVE')
    app.unmount()
  })

  it('keeps formatDate on the local date setting', () => {
    dateFormat.value = 'eu'
    const { result, app } = withFormatters('en')

    expect(result.formatDate('2025-06-15T10:30:00Z')).toMatch(/15\/06\/25/)
    app.unmount()
  })
})

describe('shared volume unit', () => {
  it('is the cubic metre sign', () => {
    expect(VOLUME_UNIT).toBe('m³')
  })

  it('formats a volume with the shared unit and the locale number format', () => {
    const { result, app } = withFormatters('en')

    expect(result.formatVolume(12_345.5)).toBe('12,345.5 m³')
    expect(result.formatVolume(null)).toBe('---')
    app.unmount()
  })
})
