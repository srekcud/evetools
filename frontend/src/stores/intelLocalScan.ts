import { defineStore } from 'pinia'
import { ref } from 'vue'
import { splitLocalList } from '@/intel/localScan'
import type { ResolvedPilot } from '@/intel/pilotRows'
import { apiRequest } from '@/services/api'
import { useIntelPilotsStore } from '@/stores/intelPilots'

const RESOLVE_BATCH_SIZE = 50

function chunksOf<Item>(items: Item[], size: number): Item[][] {
  const chunks: Item[][] = []
  for (let start = 0; start < items.length; start += size) chunks.push(items.slice(start, start + size))
  return chunks
}

export const useIntelLocalScanStore = defineStore('intelLocalScan', () => {
  const pilotsStore = useIntelPilotsStore()
  const names = ref<string[]>([])
  const ignoredCount = ref(0)
  const resolved = ref<ResolvedPilot[]>([])
  const resolving = ref(false)
  const error = ref<string | null>(null)
  let latestScan = 0

  function clear(): void {
    latestScan++
    names.value = []
    ignoredCount.value = 0
    resolved.value = []
    resolving.value = false
    error.value = null
  }

  async function scan(pastedText: string): Promise<void> {
    clear()
    const ticket = latestScan
    const split = splitLocalList(pastedText)
    names.value = split.names
    ignoredCount.value = split.ignoredCount
    if (split.names.length === 0) return

    resolving.value = true
    try {
      for (const batch of chunksOf(split.names, RESOLVE_BATCH_SIZE)) {
        const answer = await apiRequest<{ pilots: ResolvedPilot[] }>('/intel/pilots/resolve', { method: 'POST', body: JSON.stringify({ names: batch }) })
        if (ticket !== latestScan) return
        resolved.value = [...resolved.value, ...answer.pilots]
      }
    } catch (cause) {
      if (ticket === latestScan) error.value = cause instanceof Error ? cause.message : String(cause)
      return
    } finally {
      if (ticket === latestScan) resolving.value = false
    }
    if (ticket === latestScan) await pilotsStore.loadDangers(resolved.value.map(pilot => pilot.characterId))
  }

  return { names, ignoredCount, resolved, resolving, error, scan, clear }
})
