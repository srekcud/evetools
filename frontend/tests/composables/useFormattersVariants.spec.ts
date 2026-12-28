import { createApp } from 'vue'
import { createI18n } from 'vue-i18n'
import { useFormatters, dateFormat } from '@/composables/useFormatters'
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

describe('formatCost', () => {
  it('formats a known cost like an ISK amount', () => {
    const { result, app } = withFormatters('en')

    expect(result.formatCost(1_500_000)).toBe(result.formatIsk(1_500_000))
    expect(result.formatCost(0)).toBe('0')
    app.unmount()
  })

  it('shows the unknown label, never a default amount, when the cost is unknown', () => {
    const { result, app } = withFormatters('en')

    expect(result.formatCost(null)).toBe('Unknown')
    expect(result.formatCost(undefined)).toBe('Unknown')
    app.unmount()
  })

  it('follows the interface language for the unknown label', () => {
    const { result, app } = withFormatters('fr')

    expect(result.formatCost(null)).toBe('Inconnu')
    app.unmount()
  })
})

describe('formatCostDelta', () => {
  it('signs a known difference and dashes an unknown or null one', () => {
    const { result, app } = withFormatters('en')

    expect(result.formatCostDelta(2_000_000)).toBe(`+${result.formatIsk(2_000_000)}`)
    expect(result.formatCostDelta(-2_000_000)).toBe(result.formatIsk(-2_000_000))
    expect(result.formatCostDelta(0)).toBe('—')
    expect(result.formatCostDelta(null)).toBe('—')
    app.unmount()
  })
})

describe('formatMargin', () => {
  it('shows the sign and one decimal', () => {
    const { result, app } = withFormatters('en')

    expect(result.formatMargin(12.345)).toBe('+12.3%')
    expect(result.formatMargin(0)).toBe('+0.0%')
    expect(result.formatMargin(-4.25)).toBe('-4.3%')
    app.unmount()
  })

  it('shows the unknown label when the margin is unknown', () => {
    const { result, app } = withFormatters('en')

    expect(result.formatMargin(null)).toBe('Unknown')
    expect(result.formatMargin(undefined)).toBe('Unknown')
    app.unmount()
  })
})

describe('formatPercent', () => {
  it('shows one decimal without a sign', () => {
    const { result, app } = withFormatters('en')

    expect(result.formatPercent(12.345)).toBe('12.3%')
    expect(result.formatPercent(0)).toBe('0.0%')
    app.unmount()
  })

  it('shows the unknown label when the share is unknown', () => {
    const { result, app } = withFormatters('en')

    expect(result.formatPercent(null)).toBe('Unknown')
    app.unmount()
  })
})

describe('formatDate with the time', () => {
  it('keeps the short date by default', () => {
    const { result, app } = withFormatters('en')

    expect(result.formatDate('2025-06-15T10:30:00Z')).toMatch(/15\/06\/25/)
    app.unmount()
  })

  it('adds the month name and the time when asked, on the date format setting', () => {
    dateFormat.value = 'us'
    const { result, app } = withFormatters('en')

    const formatted = result.formatDate('2025-06-15T10:30:00Z', { withTime: true })

    expect(formatted).toMatch(/Jun/)
    expect(formatted).toMatch(/2025/)
    expect(formatted).toMatch(/:/)
    app.unmount()
  })
})

describe('formatDuration through the composable', () => {
  it('forwards the style and the placeholder', () => {
    const { result, app } = withFormatters('en')

    expect(result.formatDuration(3_660)).toBe('1h 1m')
    expect(result.formatDuration(3_660, { style: 'clock' })).toBe('1 h 01')
    expect(result.formatDuration(null, { placeholder: '-' })).toBe('-')
    app.unmount()
  })
})
