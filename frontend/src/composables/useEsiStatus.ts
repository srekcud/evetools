import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { safeJsonParse } from '@/services/api'

const SERVER_STATUS_URL = 'https://esi.evetech.net/latest/status/?datasource=tranquility'
const ENDPOINT_HEALTH_URL = 'https://esi.evetech.net/status.json'
const RATE_LIMITED_STATUS = 420
const MAINTENANCE_STATUS = 503
const GREEN_ENDPOINT_STATUS = 'green'

export type ServerStatusKind = 'pending' | 'ok' | 'rate_limited' | 'down'

export interface ServerStatus {
  kind: ServerStatusKind
  players: number | null
  vip: boolean
}

function playersOf(payload: unknown): number | null {
  const players = (payload as { players?: unknown } | null)?.players
  return typeof players === 'number' && Number.isFinite(players) ? players : null
}

function vipOf(payload: unknown): boolean {
  return (payload as { vip?: unknown } | null)?.vip === true
}

export function useEsiStatus() {
  const { t } = useI18n()
  const serverStatus = ref<ServerStatus>({ kind: 'pending', players: null, vip: false })
  const maintenance = ref(false)
  const maintenanceMessage = ref<string | null>(null)

  async function refreshServerStatus(): Promise<void> {
    try {
      const response = await fetch(SERVER_STATUS_URL)
      if (response.ok) {
        const payload: unknown = await response.json()
        serverStatus.value = { kind: 'ok', players: playersOf(payload), vip: vipOf(payload) }
      } else if (response.status === RATE_LIMITED_STATUS) {
        serverStatus.value = { kind: 'rate_limited', players: null, vip: false }
      } else {
        serverStatus.value = { kind: 'down', players: null, vip: false }
      }
    } catch {
      serverStatus.value = { kind: 'down', players: null, vip: false }
    }
  }

  function flagMaintenance(messageKey: string): void {
    maintenance.value = true
    maintenanceMessage.value = t(messageKey)
  }

  async function checkMaintenance(): Promise<void> {
    try {
      const response = await fetch(ENDPOINT_HEALTH_URL, {
        method: 'GET',
        headers: { Accept: 'application/json' },
      })
      if (!response.ok) {
        if (response.status === MAINTENANCE_STATUS) flagMaintenance('auth.esiMaintenanceMode')
        return
      }
      const endpoints = await safeJsonParse(response)
      if (Array.isArray(endpoints) && endpoints.every((endpoint: { status: string }) => endpoint.status !== GREEN_ENDPOINT_STATUS)) {
        flagMaintenance('auth.esiDegraded')
      }
    } catch {
      flagMaintenance('auth.cannotReachEsi')
    }
  }

  return { serverStatus, refreshServerStatus, maintenance, maintenanceMessage, checkMaintenance }
}
