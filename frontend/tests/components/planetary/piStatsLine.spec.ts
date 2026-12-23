import { mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import PiStatsLine from '@/components/planetary/PiStatsLine.vue'

const DAILY_ISK = 12_500_000
const ONE_DAY_MINUTES = 1440
const SIX_HOURS_MINUTES = 360

interface StatsLineProps {
  activeExtractors: number | null
  expiredExtractors: number | null
  totalExtractors: number | null
  expiringExtractors: number | null
  thresholdMinutes: number | null
  estimatedDailyIsk: number
}

const KNOWN_PROPS: StatsLineProps = {
  activeExtractors: 5,
  expiredExtractors: 1,
  totalExtractors: 6,
  expiringExtractors: 2,
  thresholdMinutes: ONE_DAY_MINUTES,
  estimatedDailyIsk: DAILY_ISK,
}

function mountLine(overrides: Partial<StatsLineProps> = {}, locale: 'en' | 'fr' = 'en') {
  return mount(PiStatsLine, {
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })] },
    props: { ...KNOWN_PROPS, ...overrides },
  })
}

function stat(wrapper: ReturnType<typeof mountLine>, key: string) {
  return wrapper.get(`[data-testid="pi-stat-${key}"]`)
}

describe('PiStatsLine', () => {
  it('shows the extractor counts, the expiring window and the daily ISK in one line', () => {
    const wrapper = mountLine()

    expect({
      active: stat(wrapper, 'active-extractors').text(),
      expired: stat(wrapper, 'expired-extractors').text(),
      expiring: stat(wrapper, 'expiring').text(),
      dailyIsk: stat(wrapper, 'daily-isk').text(),
    }).toEqual({
      active: expect.stringMatching(/Active extractors\s*5.*6 extractors total/),
      expired: expect.stringMatching(/Expired\s*1/),
      expiring: expect.stringMatching(/Expiring soon\s*2.*within next 24 h/),
      dailyIsk: expect.stringMatching(/12\.50 M.*ISK \/ day/),
    })
  })

  it('formats the daily ISK with the locale of the user', () => {
    expect(stat(mountLine({}, 'fr'), 'daily-isk').text()).toContain('12,50 M')
  })

  it('names the expiring threshold of the user in hours', () => {
    const text = stat(mountLine({ thresholdMinutes: SIX_HOURS_MINUTES }), 'expiring').text()

    expect(text).toMatch(/\b6\s?h/)
    expect(text).not.toMatch(/\b24\s?h/)
  })

  it('shows every unknown count as an unknown value, never as 0', () => {
    const wrapper = mountLine({ activeExtractors: null, expiredExtractors: null, totalExtractors: null, expiringExtractors: null, thresholdMinutes: null })

    for (const key of ['active-extractors', 'expired-extractors', 'expiring']) {
      expect(stat(wrapper, key).find('[title="Unknown value"]').exists()).toBe(true)
      expect(stat(wrapper, key).text()).not.toMatch(/\d/)
    }
  })

  it('keeps a known zero as 0', () => {
    const wrapper = mountLine({ expiredExtractors: 0, expiringExtractors: 0 })

    expect({ expired: stat(wrapper, 'expired-extractors').text(), expiring: stat(wrapper, 'expiring').text() })
      .toEqual({ expired: expect.stringMatching(/Expired\s*0/), expiring: expect.stringMatching(/Expiring soon\s*0/) })
  })

  it('carries no card, scan line or pulsing animation', () => {
    const html = mountLine().html()

    expect({ card: /rounded-xl/.test(html), scanLine: html.includes('scan-line'), pulse: html.includes('timer-urgent') })
      .toEqual({ card: false, scanLine: false, pulse: false })
  })
})
