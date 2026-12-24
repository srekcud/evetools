import { defineStore } from 'pinia'
import { ref } from 'vue'
import type { ChannelReport, ReportSource } from '@/intel/chatLogWatcher'
import { isExpired, reportKey } from '@/intel/relay'

export const MAX_INTEL_REPORTS = 500

export type StoredReport = ChannelReport & { source: ReportSource }

export const useIntelReportsStore = defineStore('intelReports', () => {
  const reports = ref<StoredReport[]>([])

  function addReports(incoming: ChannelReport[], source: ReportSource = 'local'): void {
    const kept = new Map<string, StoredReport>(reports.value.map(report => [reportKey(report), report]))
    const added = new Map<string, StoredReport>()
    for (const report of incoming) {
      const key = reportKey(report)
      const current = added.get(key) ?? kept.get(key)
      if (current === undefined) {
        added.set(key, { ...report, source })
      } else if (source === 'local' && current.source === 'relay') {
        kept.delete(key)
        added.set(key, { ...report, source })
      }
    }
    reports.value = [...added.values(), ...kept.values()].sort((left, right) => right.at - left.at).slice(0, MAX_INTEL_REPORTS)
  }

  function pruneExpiredRelayed(nowMs: number): void {
    reports.value = reports.value.filter(report => report.source === 'local' || !isExpired(report, nowMs))
  }

  function latestForSystem(systemId: number): StoredReport | null {
    return reports.value.find(report => report.system.id === systemId) ?? null
  }

  function clear(): void {
    reports.value = []
  }

  return { reports, addReports, pruneExpiredRelayed, latestForSystem, clear }
})
