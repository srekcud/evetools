import { enableAutoUnmount, mount } from '@vue/test-utils'
import type { Pinia } from 'pinia'
import { apiRequest } from '@/services/api'
import StartupRefreshScreen from '@/components/startup/StartupRefreshScreen.vue'
import { useStartupRefreshStore } from '@/stores/startupRefresh'
import { answerStartupRefresh, connectedSyncStore, formatLikeTheApp, installMercure, messagesFor, receiveSyncEvent, sync } from '../../startupRefreshHarness'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const JOBS_LAST_READ = '2026-12-20T09:15:00+00:00'
const CORPORATION_LAST_READ = '2026-12-17T11:30:00+00:00'
const WALLET_LAST_READ = '2026-12-21T06:05:00+00:00'
const PLANETARY_LAST_READ = '2026-12-19T14:02:00+00:00'

let pinia: Pinia

function mountScreen(locale: 'en' | 'fr') {
  return mount(StartupRefreshScreen, { attachTo: document.body, global: { plugins: [pinia, messagesFor(locale)] } })
}

function rowText(wrapper: ReturnType<typeof mountScreen>, syncType: string): string {
  return wrapper.get(`[data-testid="startup-refresh-row-${syncType}"]`).text()
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  pinia = installMercure()
  vi.mocked(apiRequest).mockReset()
})

afterEach(() => {
  vi.unstubAllGlobals()
  document.body.innerHTML = ''
})

describe('startup refresh screen', () => {
  it('lists one line per sync with its French label and state, and the last read date of the lines that did not finish', async () => {
    await connectedSyncStore()
    answerStartupRefresh([
      sync('character-assets', 'started', 1, null),
      sync('industry-jobs', 'started', 1, JOBS_LAST_READ),
      sync('planetary', 'started', 1, null),
      sync('corporation-assets', 'unavailable', 0, CORPORATION_LAST_READ),
      sync('wallet-transactions', 'up_to_date', 0, WALLET_LAST_READ),
      sync('blueprints', 'started', 1, PLANETARY_LAST_READ),
    ])
    await useStartupRefreshStore().start()
    await receiveSyncEvent('character-assets', 'completed', 100)
    await receiveSyncEvent('industry-jobs', 'error')
    await receiveSyncEvent('planetary', 'error')

    const wrapper = mountScreen('fr')

    expect(wrapper.get('[data-testid="startup-refresh-screen"]').text()).toContain('Mise à jour des données')
    expect(rowText(wrapper, 'character-assets')).toContain('Assets des personnages')
    expect(rowText(wrapper, 'character-assets')).toContain('terminée')
    expect(rowText(wrapper, 'industry-jobs')).toContain('Jobs d\'industrie')
    expect(rowText(wrapper, 'industry-jobs')).toContain('échec')
    expect(rowText(wrapper, 'industry-jobs')).toContain(`dernière lecture : ${formatLikeTheApp(JOBS_LAST_READ, 'fr')}`)
    expect(rowText(wrapper, 'industry-jobs')).not.toContain('à jour')
    expect(rowText(wrapper, 'planetary')).toContain('Colonies planétaires')
    expect(rowText(wrapper, 'planetary')).toContain('jamais lue')
    expect(rowText(wrapper, 'corporation-assets')).toContain('Assets de la corporation')
    expect(rowText(wrapper, 'corporation-assets')).toContain('indisponible')
    expect(rowText(wrapper, 'corporation-assets')).toContain(`dernière lecture : ${formatLikeTheApp(CORPORATION_LAST_READ, 'fr')}`)
    expect(rowText(wrapper, 'corporation-assets')).not.toContain('à jour')
    expect(rowText(wrapper, 'wallet-transactions')).toContain('Transactions du wallet')
    expect(rowText(wrapper, 'wallet-transactions')).toContain('à jour')
    expect(rowText(wrapper, 'wallet-transactions')).toContain(formatLikeTheApp(WALLET_LAST_READ, 'fr'))
    expect(rowText(wrapper, 'blueprints')).toContain('Blueprints')
    expect(rowText(wrapper, 'blueprints')).toContain('en attente')
  })

  it('shows the English labels and closes through the Continue without waiting link', async () => {
    await connectedSyncStore()
    answerStartupRefresh([sync('mining', 'started', 1, null), sync('planetary', 'started', 1, PLANETARY_LAST_READ)])
    await useStartupRefreshStore().start()
    await receiveSyncEvent('planetary', 'error')
    const wrapper = mountScreen('en')

    expect(wrapper.get('[data-testid="startup-refresh-screen"]').text()).toContain('Updating your data')
    expect(rowText(wrapper, 'mining')).toContain('Mining')
    expect(rowText(wrapper, 'mining')).toContain('waiting')
    expect(rowText(wrapper, 'planetary')).toContain('Planetary colonies')
    expect(rowText(wrapper, 'planetary')).toContain('failed')
    expect(rowText(wrapper, 'planetary')).toContain(`last read: ${formatLikeTheApp(PLANETARY_LAST_READ, 'en')}`)
    expect(wrapper.get('[data-testid="startup-refresh-skip"]').text()).toBe('Continue without waiting')

    await wrapper.get('[data-testid="startup-refresh-skip"]').trigger('click')

    expect(wrapper.find('[data-testid="startup-refresh-screen"]').exists()).toBe(false)
  })
})
