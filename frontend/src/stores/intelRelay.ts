import { defineStore } from 'pinia'
import { ref, watch } from 'vue'
import { fromRelayPayload, type RelayedPayload } from '@/intel/relay'
import { loadRelaySettings, saveRelaySettings, type RelaySettings } from '@/intel/relaySettings'
import { apiRequest } from '@/services/api'
import { useIntelReportsStore } from '@/stores/intelReports'

export const RELAY_REPORTS_ENDPOINT = '/intel/relay/reports'

export type RelayShareState = 'idle' | 'sending' | 'error'

type RecentRelayResponse = { reports: RelayedPayload[]; lifetimeSeconds: number }

export function causeOf(error: unknown): string {
  return error instanceof Error ? error.message : String(error)
}

export const useIntelRelayStore = defineStore('intelRelay', () => {
  const settings = ref<RelaySettings>(loadRelaySettings())
  const shareState = ref<RelayShareState>('idle')
  const sendError = ref<string | null>(null)
  const loadError = ref<string | null>(null)

  watch(settings, current => saveRelaySettings(current), { deep: true })

  function receive(payloads: RelayedPayload[]): void {
    if (!settings.value.receive) return
    useIntelReportsStore().addReports(payloads.map(fromRelayPayload), 'relay')
  }

  async function loadRecent(): Promise<void> {
    if (!settings.value.receive) return
    try {
      const recent = await apiRequest<RecentRelayResponse>(RELAY_REPORTS_ENDPOINT)
      receive(recent.reports)
      loadError.value = null
    } catch (error) {
      loadError.value = causeOf(error)
    }
  }

  return { settings, shareState, sendError, loadError, receive, loadRecent }
})
