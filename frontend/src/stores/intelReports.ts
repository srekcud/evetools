import { defineStore } from 'pinia'
import { ref } from 'vue'
import type { ChannelReport } from '@/intel/chatLogWatcher'

export const useIntelReportsStore = defineStore('intelReports', () => {
  const reports = ref<ChannelReport[]>([])

  function addReports(incoming: ChannelReport[]): void {
    void incoming
  }

  function latestForSystem(systemId: number): ChannelReport | null {
    void systemId
    return null
  }

  function clear(): void {
    reports.value = []
  }

  return { reports, addReports, latestForSystem, clear }
})
