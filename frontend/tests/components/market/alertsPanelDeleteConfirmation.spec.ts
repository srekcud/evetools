import { enableAutoUnmount, mount, type VueWrapper } from '@vue/test-utils'
import { nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import AlertsPanel from '@/components/market/AlertsPanel.vue'
import type { MarketAlert } from '@/stores/market'

const PYERITE_ALERT: MarketAlert = {
  id: 'alert-pyerite',
  typeId: 35,
  typeName: 'Pyerite',
  direction: 'below',
  threshold: 9.125,
  priceSource: 'jita_buy',
  structureId: null,
  structureName: null,
  status: 'active',
  currentPrice: 8.6875,
  triggeredAt: null,
  triggeredPrice: null,
  createdAt: '2026-11-01T09:00:00+00:00',
}

const MEXALLON_ALERT: MarketAlert = { ...PYERITE_ALERT, id: 'alert-mexallon', typeId: 36, typeName: 'Mexallon', direction: 'above', threshold: 61.5 }

function mountPanel(locale: 'en' | 'fr' = 'en'): VueWrapper {
  return mount(AlertsPanel, {
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })], stubs: { teleport: true } },
    props: { alerts: [PYERITE_ALERT, MEXALLON_ALERT] },
  })
}

function rowDeleteButtons(wrapper: VueWrapper) {
  return wrapper.findAll('tbody tr').map(row => row.findAll('button').slice(-1)[0])
}

enableAutoUnmount(afterEach)

describe('AlertsPanel delete confirmation', () => {
  it('names the item in a confirmation and emits the delete only once confirmed', async () => {
    const wrapper = mountPanel()

    await rowDeleteButtons(wrapper)[1].trigger('click')
    await nextTick()

    expect(wrapper.emitted('delete')).toBeUndefined()
    const dialog = wrapper.get('[role="alertdialog"]')
    expect(dialog.text()).toContain('Delete this price alert?')
    expect(dialog.text()).toContain('Mexallon')
    expect(dialog.text()).not.toContain('Pyerite')

    await dialog.findAll('button').find(button => button.text() === 'Delete')?.trigger('click')
    await nextTick()

    expect(wrapper.emitted('delete')).toEqual([['alert-mexallon']])
    expect(wrapper.find('[role="alertdialog"]').exists()).toBe(false)
  })

  it('emits nothing when the confirmation is cancelled', async () => {
    const wrapper = mountPanel()

    await rowDeleteButtons(wrapper)[0].trigger('click')
    await nextTick()
    await wrapper.get('[role="alertdialog"]').findAll('button').find(button => button.text() === 'Cancel')?.trigger('click')
    await nextTick()

    expect(wrapper.emitted('delete')).toBeUndefined()
    expect(wrapper.find('[role="alertdialog"]').exists()).toBe(false)
  })

  it('still opens the edit form without any confirmation', async () => {
    const wrapper = mountPanel()

    await wrapper.findAll('[data-testid="alert-edit"]')[0].trigger('click')

    expect(wrapper.emitted('edit')).toEqual([[PYERITE_ALERT]])
    expect(wrapper.find('[role="alertdialog"]').exists()).toBe(false)
  })

  it('translates the confirmation in French', async () => {
    const wrapper = mountPanel('fr')

    await rowDeleteButtons(wrapper)[0].trigger('click')
    await nextTick()

    const text = wrapper.get('[role="alertdialog"]').text()
    expect(text).toContain("Supprimer cette alerte de prix ?")
    expect(text).toContain('Pyerite')
  })
})
