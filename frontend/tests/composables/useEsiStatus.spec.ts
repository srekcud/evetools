import { enableAutoUnmount, mount } from '@vue/test-utils'
import { defineComponent } from 'vue'
import { createI18n } from 'vue-i18n'
import { useEsiStatus } from '@/composables/useEsiStatus'
import en from '@/i18n/locales/en.json'

enableAutoUnmount(afterEach)

const SERVER_STATUS_URL = 'https://esi.evetech.net/latest/status/?datasource=tranquility'
const ENDPOINT_HEALTH_URL = 'https://esi.evetech.net/status.json'

function stubFetch(answers: Record<string, Response | 'network-error'>): void {
  vi.stubGlobal('fetch', vi.fn(async (input: RequestInfo | URL) => {
    const answer = answers[String(input)]
    if (answer === undefined || answer === 'network-error') throw new TypeError('network down')
    return answer
  }))
}

function json(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), { status })
}

function mountEsiStatus() {
  let api!: ReturnType<typeof useEsiStatus>
  const Harness = defineComponent({
    setup() {
      api = useEsiStatus()
      return () => null
    },
  })
  mount(Harness, { global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] } })
  return api
}

describe('useEsiStatus server status', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('is pending before the first read', () => {
    stubFetch({})

    expect(mountEsiStatus().serverStatus.value).toEqual({ kind: 'pending', players: null, vip: false })
  })

  it('reads the players and the VIP mode of an open server', async () => {
    stubFetch({ [SERVER_STATUS_URL]: json({ players: 321, vip: true }) })
    const esi = mountEsiStatus()

    await esi.refreshServerStatus()

    expect(esi.serverStatus.value).toEqual({ kind: 'ok', players: 321, vip: true })
  })

  it('keeps a missing or non numeric player count as null, never as 0, and a real 0 as 0', async () => {
    stubFetch({ [SERVER_STATUS_URL]: json({ vip: false }) })
    const missing = mountEsiStatus()
    await missing.refreshServerStatus()
    stubFetch({ [SERVER_STATUS_URL]: json({ players: '12', vip: false }) })
    const textual = mountEsiStatus()
    await textual.refreshServerStatus()
    stubFetch({ [SERVER_STATUS_URL]: json({ players: 0, vip: false }) })
    const empty = mountEsiStatus()
    await empty.refreshServerStatus()

    expect([missing.serverStatus.value.players, textual.serverStatus.value.players, empty.serverStatus.value.players]).toEqual([null, null, 0])
  })

  it('distinguishes the rate limit (420) from a down ESI (other status and network error)', async () => {
    stubFetch({ [SERVER_STATUS_URL]: json({}, 420) })
    const limited = mountEsiStatus()
    await limited.refreshServerStatus()
    stubFetch({ [SERVER_STATUS_URL]: json({}, 503) })
    const unavailable = mountEsiStatus()
    await unavailable.refreshServerStatus()
    stubFetch({ [SERVER_STATUS_URL]: 'network-error' })
    const unreachable = mountEsiStatus()
    await unreachable.refreshServerStatus()

    expect([limited.serverStatus.value.kind, unavailable.serverStatus.value.kind, unreachable.serverStatus.value.kind]).toEqual(['rate_limited', 'down', 'down'])
  })
})

describe('useEsiStatus endpoint health', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('reports no maintenance while at least one endpoint is green', async () => {
    stubFetch({ [ENDPOINT_HEALTH_URL]: json([{ status: 'green' }, { status: 'red' }]) })
    const esi = mountEsiStatus()

    await esi.checkMaintenance()

    expect({ maintenance: esi.maintenance.value, message: esi.maintenanceMessage.value }).toEqual({ maintenance: false, message: null })
  })

  it('reports a degraded ESI when no endpoint is green', async () => {
    stubFetch({ [ENDPOINT_HEALTH_URL]: json([{ status: 'red' }, { status: 'yellow' }]) })
    const esi = mountEsiStatus()

    await esi.checkMaintenance()

    expect({ maintenance: esi.maintenance.value, message: esi.maintenanceMessage.value }).toEqual({ maintenance: true, message: en.auth.esiDegraded })
  })

  it('reports the maintenance mode on a 503 and an unreachable ESI on a network error', async () => {
    stubFetch({ [ENDPOINT_HEALTH_URL]: json({}, 503) })
    const maintenance = mountEsiStatus()
    await maintenance.checkMaintenance()
    stubFetch({ [ENDPOINT_HEALTH_URL]: 'network-error' })
    const unreachable = mountEsiStatus()
    await unreachable.checkMaintenance()

    expect([maintenance.maintenanceMessage.value, unreachable.maintenanceMessage.value]).toEqual([en.auth.esiMaintenanceMode, en.auth.cannotReachEsi])
  })
})
