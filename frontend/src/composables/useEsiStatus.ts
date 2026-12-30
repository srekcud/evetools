import { onMounted, onUnmounted, ref } from 'vue'

const ESI_STATUS_URL = 'https://esi.evetech.net/latest/status/?datasource=tranquility'
const ESI_STATUS_REFRESH_MS = 300_000
const ESI_RATE_LIMITED_STATUS = 420

export interface EsiStatus {
  players: number
  server_version: string
  start_time: string
  vip: boolean
}

const status = ref<EsiStatus | null>(null)
const error = ref(false)
const rateLimited = ref(false)

let mountedConsumers = 0
let lastReadAt: number | null = null
let nextRead: ReturnType<typeof setTimeout> | null = null

async function readEsiStatus(): Promise<void> {
  lastReadAt = Date.now()
  try {
    const response = await fetch(ESI_STATUS_URL)
    if (response.ok) {
      status.value = await response.json()
      error.value = false
      rateLimited.value = false
    } else if (response.status === ESI_RATE_LIMITED_STATUS) {
      error.value = false
      rateLimited.value = true
    } else {
      error.value = true
      rateLimited.value = false
    }
  } catch {
    error.value = true
    rateLimited.value = false
  }
}

function msUntilNextRead(): number {
  if (lastReadAt === null) return 0
  return Math.max(0, ESI_STATUS_REFRESH_MS - (Date.now() - lastReadAt))
}

function scheduleNextRead(): void {
  nextRead = setTimeout(async () => {
    await readEsiStatus()
    if (mountedConsumers > 0) scheduleNextRead()
  }, msUntilNextRead())
}

function consumerMounted(): void {
  mountedConsumers++
  if (mountedConsumers === 1) scheduleNextRead()
}

function consumerUnmounted(): void {
  mountedConsumers--
  if (mountedConsumers > 0) return
  if (nextRead !== null) clearTimeout(nextRead)
  nextRead = null
}

export function useEsiStatus() {
  onMounted(consumerMounted)
  onUnmounted(consumerUnmounted)

  return { status, error, rateLimited }
}
