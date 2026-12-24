import { defineStore } from 'pinia'
import { ref } from 'vue'
import type { ChannelReport } from '@/intel/chatLogWatcher'

export const MAX_INTEL_REPORTS = 500

export const useIntelReportsStore = defineStore('intelReports', () => {
  const reports = ref<ChannelReport[]>([])

  function addReports(incoming: ChannelReport[]): void {
    reports.value = [...incoming, ...reports.value].sort((left, right) => right.at - left.at).slice(0, MAX_INTEL_REPORTS)
  }

  function latestForSystem(systemId: number): ChannelReport | null {
    return reports.value.find(report => report.system.id === systemId) ?? null
  }

  function clear(): void {
    reports.value = []
  }

  return { reports, addReports, latestForSystem, clear }
})
