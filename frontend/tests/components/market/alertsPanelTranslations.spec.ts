import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import AlertsPanel from '@/components/market/AlertsPanel.vue'
import type { MarketAlert } from '@/stores/market'
import { expectNoneOf, type TestLocale } from '../../localeTexts'

const PYERITE_ALERT: MarketAlert = {
  id: 'alert-pyerite',
  typeId: 35,
  typeName: 'Pyerite',
  direction: 'below',
  threshold: 9.125,
  priceSource: 'jita_buy',
  structureId: null,
  structureName: null,
  status: 'triggered',
  currentPrice: 8.6875,
  triggeredAt: '2026-11-09T18:30:00+00:00',
  triggeredPrice: 8.6875,
  createdAt: '2026-11-01T09:00:00+00:00',
}

const MEXALLON_ALERT: MarketAlert = {
  id: 'alert-mexallon',
  typeId: 36,
  typeName: 'Mexallon',
  direction: 'above',
  threshold: 61.5,
  priceSource: 'jita_sell',
  structureId: null,
  structureName: null,
  status: 'active',
  currentPrice: 55.25,
  triggeredAt: null,
  triggeredPrice: null,
  createdAt: '2026-11-02T10:00:00+00:00',
}

const ISOGEN_ALERT: MarketAlert = { ...MEXALLON_ALERT, id: 'alert-isogen', typeId: 37, typeName: 'Isogen', status: 'expired', threshold: 112.75 }

function panelText(locale: TestLocale, alerts: MarketAlert[]): string {
  const wrapper = mount(AlertsPanel, {
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })] },
    props: { alerts },
  })
  return wrapper.text()
}

function headerTexts(locale: TestLocale): string[] {
  const wrapper = mount(AlertsPanel, {
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })] },
    props: { alerts: [PYERITE_ALERT, MEXALLON_ALERT] },
  })
  return wrapper.findAll('thead th').map(header => header.text())
}

enableAutoUnmount(afterEach)

describe('AlertsPanel in french', () => {
  it('titles the panel, counts one, three and zero alerts and heads the columns in french', () => {
    const one = panelText('fr', [PYERITE_ALERT])
    const three = panelText('fr', [PYERITE_ALERT, MEXALLON_ALERT, ISOGEN_ALERT])
    const none = panelText('fr', [])
    const headers = headerTexts('fr')

    expect(one).toMatch(/Alertes de prix actives/)
    expect(one).toMatch(/\b1 alerte(?!s)/)
    expect(three).toMatch(/\b3 alertes\b/)
    expect(none).toMatch(/\b0 alertes?\b/)
    for (const text of [one, three, none]) expectNoneOf(text, ['Price Alerts', ' alerts'])
    expect(headers).toHaveLength(7)
    expect(headers[0]).toMatch(/Objet/)
    expect(headers[4]).toMatch(/Statut/)
    expect(headers[5]).toMatch(/Créée/)
    expectNoneOf(headers.join(' '), ['Item', 'Status', 'Created'])
    expectNoneOf(panelText('fr', [PYERITE_ALERT, MEXALLON_ALERT]), ['Jita Sell', 'Jita Buy'])
  })
})

describe('AlertsPanel in english', () => {
  it('titles the panel with a complete english title and counts one alert, three alerts and zero alerts', () => {
    const one = panelText('en', [PYERITE_ALERT])
    const three = panelText('en', [PYERITE_ALERT, MEXALLON_ALERT, ISOGEN_ALERT])
    const none = panelText('en', [])

    expect(one).toMatch(/Active price alerts/)
    expect(one).toMatch(/\b1 alert\b/)
    expect(three).toMatch(/\b3 alerts\b/)
    expect(none).toMatch(/\b0 alerts\b/)
    for (const text of [one, three, none]) expectNoneOf(text, ['Price Alerts'])
  })
})
