import { enableAutoUnmount, flushPromises, mount, RouterLinkStub, type DOMWrapper, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import type { CorporationRoleAccess } from '@/composables/useCorporationRoleAccess'
import { apiRequest } from '@/services/api'
import MiningStructures from '@/views/Mining/MiningStructures.vue'
import {
  CORPORATION_ALPHA,
  CORPORATION_BETA,
  DEEP_CORE,
  FUEL_DEPOT,
  LONG_STRUCTURE_NAME,
  ROCK_HOLLOW,
  STRUCTURES_PATH,
  UNREAD_FUEL_DRILL,
  structuresOf,
  structuresResponse,
} from '../../components/mining-module/corporationStructuresFixtures'

const route = reactive<{ params: Record<string, string>; query: Record<string, string>; hash: string }>({ params: {}, query: {}, hash: '' })
const { router } = vi.hoisted(() => ({ router: { push: vi.fn(), replace: vi.fn() } }))

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => router) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

enableAutoUnmount(afterEach)

function roleMissing(corporationId: number): CorporationRoleAccess {
  return {
    corporationId,
    status: 'role_missing',
    requiredRole: 'Station_Manager',
    characters: [{ characterId: 2112000001, name: 'Ilyra Voss', isMain: true, state: 'without_role', roles: ['Accountant'] }],
  }
}

function reconnect(corporationId: number): CorporationRoleAccess {
  return {
    corporationId,
    status: 'reconnect',
    requiredRole: 'Station_Manager',
    characters: [{ characterId: 2112000001, name: 'Ilyra Voss', isMain: true, state: 'reconnect', roles: null }],
  }
}

function accessPath(corporationId: number): string {
  return `/mining/corporation-role-access/${corporationId}?feature=extractions`
}

async function mountStructures(loaded: unknown, routes: Record<string, unknown> = {}): Promise<VueWrapper> {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
    if (endpoint === STRUCTURES_PATH) {
      if (loaded instanceof Error) throw loaded
      return loaded as never
    }
    if (endpoint in routes) return routes[endpoint] as never
    return null as never
  })
  const wrapper = mount(MiningStructures, {
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })],
      stubs: { MainLayout: { template: '<div><slot /></div>' }, LoadingSpinner: true, RouterLink: RouterLinkStub },
    },
  })
  await flushPromises()
  await flushPromises()
  return wrapper
}

function textOf(row: DOMWrapper<Element>, selector: string): string | null {
  const cell = row.find(selector)
  return cell.exists() ? cell.text() : null
}

function summaryOf(row: DOMWrapper<Element>) {
  const fuel = textOf(row, '[data-fuel-days]')
  return {
    name: textOf(row, '[data-structure-name]'),
    type: textOf(row, '[data-structure-type]'),
    system: textOf(row, '[data-structure-system]'),
    fuelDays: fuel === null ? null : (fuel.match(/\d+(\.\d+)?/)?.[0] ?? null),
    health: row.get('[data-structure-health]').attributes('data-structure-health'),
    healthLabel: textOf(row, '[data-structure-health]'),
    offlineServices: textOf(row, '[data-offline-services]'),
  }
}

describe('MiningStructures table', () => {
  it('lists the structures of each corporation in the order of the API, with type, system, fuel days, health and offline services', async () => {
    const wrapper = await mountStructures(structuresResponse(
      structuresOf({ corporationId: CORPORATION_ALPHA, structures: [ROCK_HOLLOW, DEEP_CORE, FUEL_DEPOT, UNREAD_FUEL_DRILL] }),
      structuresOf({ corporationId: CORPORATION_BETA, lastSuccessAt: '2027-01-01T10:00:00+00:00', structures: [FUEL_DEPOT] }),
    ))

    const alpha = wrapper.get(`[data-corporation="${CORPORATION_ALPHA}"]`)
    expect(wrapper.findAll('[data-corporation]').map(section => section.attributes('data-corporation'))).toEqual([String(CORPORATION_ALPHA), String(CORPORATION_BETA)])
    expect(alpha.findAll('[data-structure-id]').map(row => row.attributes('data-structure-id'))).toEqual(['1035000000302', '1035000000303', '1035000000301', '1035000000304'])
    expect(alpha.findAll('[data-structure-id]').map(summaryOf).slice(0, 3)).toEqual([
      { name: 'NOL-M9 - Rock Hollow', type: 'Athanor', system: 'NOL-M9', fuelDays: '2.5', health: 'low-fuel', healthLabel: 'Low fuel', offlineServices: null },
      { name: LONG_STRUCTURE_NAME, type: 'Tatara', system: 'Ihakana', fuelDays: '5.8', health: 'offline-service', healthLabel: 'Service offline', offlineServices: 'Reprocessing, Reactor' },
      { name: 'Jaspet - Fuel Depot', type: 'Astrahus', system: 'Jaspet', fuelDays: '12.5', health: 'ok', healthLabel: 'OK', offlineServices: null },
    ])
    expect(alpha.get('time[data-last-success-at]').text()).toBe('2027-01-01 11:30')
    expect(wrapper.get(`[data-corporation="${CORPORATION_BETA}"] time[data-last-success-at]`).text()).toBe('2027-01-01 10:00')
    expect(wrapper.get(`[data-corporation="${CORPORATION_BETA}"]`).findAll('[data-structure-id]')).toHaveLength(1)
  })

  it('shows an unknown fuel as unknown, with no number and never as ok', async () => {
    const wrapper = await mountStructures(structuresResponse(structuresOf({ structures: [UNREAD_FUEL_DRILL] })))

    const row = wrapper.get('[data-structure-id="1035000000304"]')
    expect(row.find('[data-fuel-days]').exists()).toBe(false)
    expect(row.find('[data-fuel-unknown]').exists()).toBe(true)
    expect(row.get('[data-structure-health]').attributes('data-structure-health')).toBe('unknown')
    expect(row.get('[data-structure-health]').text()).toBe('Unknown')
    expect(row.find('[data-structure-health="ok"]').exists()).toBe(false)
    expect(row.text()).not.toMatch(/\bOK\b/)
  })

  it('truncates a long structure name and keeps the full name in its title', async () => {
    const wrapper = await mountStructures(structuresResponse(structuresOf({ structures: [DEEP_CORE] })))

    const name = wrapper.get('[data-structure-id="1035000000303"] [data-structure-name]')
    expect(name.attributes('title')).toBe(LONG_STRUCTURE_NAME)
    expect(name.classes()).toContain('truncate')
  })

  it('says a corporation read successfully has no structure, and nothing else', async () => {
    const wrapper = await mountStructures(structuresResponse(structuresOf({ structures: [] })))

    const section = wrapper.get(`[data-corporation="${CORPORATION_ALPHA}"]`)
    expect(section.find('[data-empty-structures]').exists()).toBe(true)
    expect(section.findAll('[data-structure-id]')).toHaveLength(0)
    expect(section.find('[data-access-state]').exists()).toBe(false)
  })
})

describe('MiningStructures access and errors', () => {
  it('replaces the table by the card of the missing Station_Manager role, without saying the corporation has no structure', async () => {
    const wrapper = await mountStructures(
      structuresResponse(structuresOf({ corporationId: CORPORATION_BETA, access: 'denied', structures: [] })),
      { [accessPath(CORPORATION_BETA)]: roleMissing(CORPORATION_BETA) },
    )

    const card = wrapper.get(`[data-corporation="${CORPORATION_BETA}"] [data-access-required]`)
    expect(card.attributes('data-access-state')).toBe('role_missing')
    expect(card.text()).toContain('Station_Manager')
    expect(wrapper.find('[data-empty-structures]').exists()).toBe(false)
  })

  it('shows the reconnection state with a link to the characters page', async () => {
    const wrapper = await mountStructures(
      structuresResponse(structuresOf({ access: 'reconnect', lastSuccessAt: null, structures: [] })),
      { [accessPath(CORPORATION_ALPHA)]: reconnect(CORPORATION_ALPHA) },
    )

    expect(wrapper.get('[data-access-required]').attributes('data-access-state')).toBe('reconnect')
    const links = wrapper.findAllComponents(RouterLinkStub).map(link => link.props('to'))
    expect(links).toContainEqual({ name: 'characters' })
  })

  it('shows the access sentence of a corporation in ESI error or never synced, without an empty state', async () => {
    const wrapper = await mountStructures(structuresResponse(
      structuresOf({ corporationId: CORPORATION_ALPHA, access: 'error', lastSuccessAt: null }),
      structuresOf({ corporationId: CORPORATION_BETA, access: 'never_synced', lastSuccessAt: null }),
    ))

    expect(wrapper.get(`[data-corporation="${CORPORATION_ALPHA}"] [data-access-state]`).attributes('data-access-state')).toBe('error')
    expect(wrapper.get(`[data-corporation="${CORPORATION_BETA}"] [data-access-state]`).attributes('data-access-state')).toBe('never_synced')
    expect(wrapper.find('[data-empty-structures]').exists()).toBe(false)
  })

  it('shows an alert when the structures cannot be loaded', async () => {
    vi.spyOn(console, 'error').mockImplementation(() => {})

    const wrapper = await mountStructures(new Error('HTTP 500'))

    expect(wrapper.find('[role="alert"]').exists()).toBe(true)
    expect(wrapper.find('[data-structure-id]').exists()).toBe(false)
  })
})
