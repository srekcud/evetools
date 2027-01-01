import { defineStore } from 'pinia'
import { ref } from 'vue'
import type { PilotCard, PilotSummary } from '@/intel/pilotDanger'
import { apiRequest } from '@/services/api'

const DANGER_BATCH_SIZE = 20

type DangerResponse = {
  retryAfterSeconds: number | null
  pilots: PilotSummary[]
}

function causeText(cause: unknown): string {
  return cause instanceof Error ? cause.message : String(cause)
}

function chunksOf<Item>(items: Item[], size: number): Item[][] {
  const chunks: Item[][] = []
  for (let start = 0; start < items.length; start += size) chunks.push(items.slice(start, start + size))
  return chunks
}

export const useIntelPilotsStore = defineStore('intelPilots', () => {
  const dangers = ref(new Map<number, PilotSummary>())
  const cards = ref(new Map<number, PilotCard>())
  const retryAfterSeconds = ref<number | null>(null)
  const errors = ref<{ dangers: string | null; card: string | null }>({ dangers: null, card: null })
  const loadingDangerIds = new Set<number>()
  const cardLoadsInFlight = new Map<number, Promise<void>>()

  function keepSummaries(summaries: PilotSummary[]): void {
    const merged = new Map(dangers.value)
    for (const summary of summaries) merged.set(summary.characterId, summary)
    dangers.value = merged
  }

  async function loadBatch(batch: number[]): Promise<boolean> {
    let remaining = batch
    while (remaining.length > 0) {
      let response: DangerResponse
      try {
        response = await apiRequest<DangerResponse>(`/intel/pilots/danger?ids=${remaining.join(',')}`)
      } catch (cause) {
        errors.value.dangers = causeText(cause)
        return false
      }
      keepSummaries(response.pilots)
      retryAfterSeconds.value = response.retryAfterSeconds
      if (response.retryAfterSeconds !== null) return false
      remaining = response.pilots.filter(summary => summary.state === 'pending').map(summary => summary.characterId)
    }
    return true
  }

  async function loadDangers(characterIds: number[]): Promise<void> {
    const ids = [...new Set(characterIds)].filter(characterId => !loadingDangerIds.has(characterId))
    if (ids.length === 0) return
    ids.forEach(characterId => loadingDangerIds.add(characterId))
    errors.value.dangers = null
    try {
      for (const batch of chunksOf(ids, DANGER_BATCH_SIZE)) {
        if (!(await loadBatch(batch))) return
      }
    } finally {
      ids.forEach(characterId => loadingDangerIds.delete(characterId))
    }
  }

  async function fetchCard(characterId: number): Promise<void> {
    errors.value.card = null
    try {
      const card = await apiRequest<PilotCard>(`/intel/pilots/card?characterId=${characterId}`)
      cards.value = new Map(cards.value).set(characterId, card)
    } catch (cause) {
      errors.value.card = causeText(cause)
    } finally {
      cardLoadsInFlight.delete(characterId)
    }
  }

  function loadCard(characterId: number): Promise<void> {
    if (cards.value.has(characterId)) return Promise.resolve()
    const inFlight = cardLoadsInFlight.get(characterId)
    if (inFlight !== undefined) return inFlight
    const started = fetchCard(characterId)
    cardLoadsInFlight.set(characterId, started)
    return started
  }

  function forgetCard(characterId: number): void {
    if (!cards.value.has(characterId)) return
    const remaining = new Map(cards.value)
    remaining.delete(characterId)
    cards.value = remaining
  }

  return { dangers, cards, retryAfterSeconds, errors, loadDangers, loadCard, forgetCard }
})
