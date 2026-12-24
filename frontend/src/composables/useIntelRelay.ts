import { storeToRefs } from 'pinia'
import { onScopeDispose, watch } from 'vue'
import type { StoredReport } from '@/stores/intelReports'
import { isExpired, reportKey, toRelayPayload } from '@/intel/relay'
import { apiRequest } from '@/services/api'
import { causeOf, RELAY_REPORTS_ENDPOINT, useIntelRelayStore } from '@/stores/intelRelay'
import { useIntelReportsStore } from '@/stores/intelReports'

const BATCH_WINDOW_MS = 1000
const PRUNE_INTERVAL_MS = 30_000
const MAX_BATCH_SIZE = 20
const MAX_SENT_KEYS = 1000

export function useIntelRelay(): void {
  const relay = useIntelRelayStore()
  const reportsStore = useIntelReportsStore()
  const { reports } = storeToRefs(reportsStore)
  const sentKeys = new Set<string>()
  let batchTimer: ReturnType<typeof setTimeout> | null = null
  let sendInFlight = false

  function unsentFreshReports(): StoredReport[] {
    const nowMs = Date.now()
    return reports.value.filter(report => report.source === 'local' && !isExpired(report, nowMs) && !sentKeys.has(reportKey(report)))
  }

  function rememberSent(batch: StoredReport[]): void {
    for (const report of batch) sentKeys.add(reportKey(report))
    for (const oldestKey of sentKeys) {
      if (sentKeys.size <= MAX_SENT_KEYS) break
      sentKeys.delete(oldestKey)
    }
  }

  function scheduleBatch(): void {
    if (batchTimer !== null) return
    batchTimer = setTimeout(() => void sendBatch(), BATCH_WINDOW_MS)
  }

  async function sendBatch(): Promise<void> {
    batchTimer = null
    if (!relay.settings.share || sendInFlight) return
    const batch = unsentFreshReports().slice(0, MAX_BATCH_SIZE)
    if (batch.length === 0) return
    sendInFlight = true
    relay.shareState = 'sending'
    try {
      await apiRequest(RELAY_REPORTS_ENDPOINT, { method: 'POST', body: JSON.stringify({ reports: batch.map(toRelayPayload) }) })
    } catch (error) {
      relay.shareState = 'error'
      relay.sendError = causeOf(error)
      sendInFlight = false
      return
    }
    sendInFlight = false
    rememberSent(batch)
    relay.shareState = 'idle'
    relay.sendError = null
    if (unsentFreshReports().length > 0) scheduleBatch()
  }

  watch([reports, () => relay.settings.share], () => {
    if (relay.settings.share && unsentFreshReports().length > 0) scheduleBatch()
  })

  const pruneTimer = setInterval(() => reportsStore.pruneExpiredRelayed(Date.now()), PRUNE_INTERVAL_MS)

  onScopeDispose(() => {
    clearInterval(pruneTimer)
    if (batchTimer !== null) clearTimeout(batchTimer)
  })
}
