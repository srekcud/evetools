import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import EscalationsTab from '@/components/ledger/EscalationsTab.vue'
import EscalationRow from '@/components/escalation/EscalationRow.vue'
import { useEscalationStore, type Escalation } from '@/stores/escalation'

const FAR_FUTURE = '2099-01-01T00:00:00+00:00'
const PAST = '2020-01-01T00:00:00+00:00'

function escalation(overrides: Partial<Escalation> & { id: string }): Escalation {
  return {
    characterId: 2112000001,
    characterName: 'Ilyra Castell',
    type: 'Serpentis Hideaway',
    solarSystemId: 30000142,
    solarSystemName: 'Jita',
    securityStatus: -0.5,
    price: 100,
    visibility: 'perso',
    bmStatus: 'bm',
    saleStatus: 'envente',
    notes: null,
    corporationId: 98000001,
    expiresAt: FAR_FUTURE,
    createdAt: '2026-11-09T08:00:00+00:00',
    updatedAt: '2026-11-09T08:00:00+00:00',
    isOwner: true,
    ...overrides,
  }
}

const ACTIVE_FOR_SALE_WITH_BM = escalation({ id: 'active-bm', price: 100, bmStatus: 'bm' })
const ACTIVE_FOR_SALE_WITHOUT_BM = escalation({ id: 'active-new', price: 50, bmStatus: 'nouveau' })
const SOLD = escalation({ id: 'sold', price: 30, saleStatus: 'vendu', bmStatus: 'bm' })
const EXPIRED_FOR_SALE = escalation({ id: 'expired', price: 20, expiresAt: PAST, bmStatus: 'nouveau' })

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
})

async function mountTab(locale: 'en' | 'fr' = 'en') {
  const escalationStore = useEscalationStore()
  vi.spyOn(escalationStore, 'fetchEscalations').mockResolvedValue(undefined as never)
  vi.spyOn(escalationStore, 'fetchCorpEscalations').mockResolvedValue(undefined as never)
  escalationStore.escalations = [ACTIVE_FOR_SALE_WITH_BM, ACTIVE_FOR_SALE_WITHOUT_BM, SOLD, EXPIRED_FOR_SALE]
  const wrapper = mount(EscalationsTab, {
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })], stubs: { teleport: true } },
  })
  await flushPromises()
  return wrapper
}

function cell(wrapper: Awaited<ReturnType<typeof mountTab>>, key: string) {
  return wrapper.get(`[data-testid="summary-band-cell-${key}"]`)
}

function shownIds(wrapper: Awaited<ReturnType<typeof mountTab>>): string[] {
  return wrapper.findAllComponents(EscalationRow).map(row => row.props('escalation').id).sort()
}

describe('EscalationsTab counter row', () => {
  it('counts the escalations in compact cells, with the ISK of the sales through formatIsk', async () => {
    const wrapper = await mountTab()

    expect({
      active: cell(wrapper, 'active').text(),
      forSale: cell(wrapper, 'forSale').text(),
      sold: cell(wrapper, 'sold').text(),
    }).toEqual({
      active: expect.stringContaining('2'),
      forSale: expect.stringMatching(/3.*170\.00 M/),
      sold: expect.stringMatching(/1.*30\.00 M/),
    })
  })

  it('formats the ISK of the sales with the locale of the user', async () => {
    const wrapper = await mountTab('fr')

    expect(cell(wrapper, 'forSale').text()).toContain('170,00 M')
  })

  it('splits the escalations without and with a BM', async () => {
    const wrapper = await mountTab()

    expect({ withoutBm: cell(wrapper, 'withoutBm').text(), withBm: cell(wrapper, 'withBm').text() })
      .toEqual({ withoutBm: expect.stringContaining('2'), withBm: expect.stringContaining('2') })
  })

  it('carries no card, hover lift or light sweep, and writes no amount as « m ISK »', async () => {
    const wrapper = await mountTab()
    const html = wrapper.get('[role="group"]').html()

    expect({ rounded: html.includes('rounded-2xl'), lift: html.includes('-translate-y-1'), sweep: html.includes('translate-x-full'), manualIsk: /\dm ISK/.test(wrapper.text()) })
      .toEqual({ rounded: false, lift: false, sweep: false, manualIsk: false })
  })

  it('starts on the active escalations, with the Active cell pressed', async () => {
    const wrapper = await mountTab()

    expect({ shown: shownIds(wrapper), pressed: cell(wrapper, 'active').attributes('aria-pressed') })
      .toEqual({ shown: ['active-bm', 'active-new'], pressed: 'true' })
  })

  it('shows the sold escalations when the Sold cell is pressed, and comes back when it is pressed again', async () => {
    const wrapper = await mountTab()

    await cell(wrapper, 'sold').trigger('click')
    const afterFirstPress = { shown: shownIds(wrapper), pressed: cell(wrapper, 'sold').attributes('aria-pressed'), activePressed: cell(wrapper, 'active').attributes('aria-pressed') }
    await cell(wrapper, 'sold').trigger('click')

    expect({ afterFirstPress, afterSecondPress: shownIds(wrapper) })
      .toEqual({ afterFirstPress: { shown: ['sold'], pressed: 'true', activePressed: 'false' }, afterSecondPress: ['active-bm', 'active-new'] })
  })

  it('shows every escalation on sale, expired ones included, when the For sale cell is pressed', async () => {
    const wrapper = await mountTab()

    await cell(wrapper, 'forSale').trigger('click')

    expect(shownIds(wrapper)).toEqual(['active-bm', 'active-new', 'expired'])
  })

  it('keeps the existing Active and All status buttons working', async () => {
    const wrapper = await mountTab()
    const allButton = wrapper.findAll('button').find(button => button.text() === en.escalations.filters.all)

    await allButton?.trigger('click')

    expect(shownIds(wrapper)).toEqual(['active-bm', 'active-new', 'expired', 'sold'])
  })
})
