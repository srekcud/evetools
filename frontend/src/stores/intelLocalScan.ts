import { defineStore } from 'pinia'
import { ref } from 'vue'
import { splitLocalList } from '@/intel/localScan'
import type { PilotCard } from '@/intel/pilotDanger'
import type { ResolvedPilot } from '@/intel/pilotRows'
import { apiRequest } from '@/services/api'
import { useIntelPilotsStore } from '@/stores/intelPilots'

const RESOLVE_BATCH_SIZE = 50

export type MarkerRead = {
  state: 'paused' | 'failed'
  retryAfterSeconds: number | null
  cause: string | null
}

type Pause = { retryAfterSeconds: number | null }

function pauseOf(card: PilotCard): Pause | null {
  if (card.zkillboard.state === 'unavailable') return { retryAfterSeconds: card.zkillboard.retryAfterSeconds }
  if (card.zkillboard.hotdrop.state === 'unavailable') return { retryAfterSeconds: card.zkillboard.hotdrop.retryAfterSeconds }
  return null
}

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
  const markerReads = ref(new Map<string, MarkerRead>())
  const readingGroupKey = ref<string | null>(null)
  let latestScan = 0

  function clear(): void {
    latestScan++
    names.value = []
    ignoredCount.value = 0
    resolved.value = []
    resolving.value = false
    error.value = null
    markerReads.value = new Map()
    readingGroupKey.value = null
  }

  function keepMarkerRead(groupKey: string, read: MarkerRead | null): void {
    const updated = new Map(markerReads.value)
    if (read === null) updated.delete(groupKey)
    else updated.set(groupKey, read)
    markerReads.value = updated
  }

  async function readMarkers(groupKey: string, characterIds: readonly number[]): Promise<void> {
    if (readingGroupKey.value !== null) return
    const ticket = latestScan
    readingGroupKey.value = groupKey
    keepMarkerRead(groupKey, null)
    try {
      for (const characterId of characterIds) {
        const known = pilotsStore.cards.get(characterId)
        if (known !== undefined && pauseOf(known) !== null) pilotsStore.forgetCard(characterId)
        await pilotsStore.loadCard(characterId)
        if (ticket !== latestScan) return
        const card = pilotsStore.cards.get(characterId)
        if (card === undefined) {
          keepMarkerRead(groupKey, { state: 'failed', retryAfterSeconds: null, cause: pilotsStore.errors.card })
          return
        }
        const pause = pauseOf(card)
        if (pause !== null) {
          keepMarkerRead(groupKey, { state: 'paused', retryAfterSeconds: pause.retryAfterSeconds, cause: null })
          return
        }
      }
    } finally {
      if (ticket === latestScan) readingGroupKey.value = null
    }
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

  return { names, ignoredCount, resolved, resolving, error, markerReads, readingGroupKey, scan, clear, readMarkers }
})
