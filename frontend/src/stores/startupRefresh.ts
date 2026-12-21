import { defineStore } from 'pinia'
import { ref } from 'vue'

export type StartupRefreshPhase = 'idle' | 'running' | 'done'

export type StartupRefreshRowState = 'waiting' | 'running' | 'completed' | 'failed' | 'upToDate' | 'unavailable' | 'timedOut'

export interface StartupRefreshRow {
  syncType: string
  state: StartupRefreshRowState
  progress: number | null
  lastReadAt: string | null
}

export const useStartupRefreshStore = defineStore('startupRefresh', () => {
  const phase = ref<StartupRefreshPhase>('idle')
  const rows = ref<StartupRefreshRow[]>([])

  async function start(): Promise<void> {}

  function skip(): void {}

  return { phase, rows, start, skip }
})
