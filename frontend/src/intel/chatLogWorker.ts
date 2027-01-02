import { ChatLogWatcher } from '@/intel/chatLogWatcher'
import type { ChatLogWorkerCommand, ChatLogWorkerMessage, ChatLogWorkerStart } from '@/intel/chatLogWorkerProtocol'
import type { ShipLookup, SolarSystemRef, SystemLookup } from '@/intel/intelReportParser'

type WorkerScope = {
  onmessage: ((event: MessageEvent<ChatLogWorkerCommand>) => void) | null
  postMessage: (message: ChatLogWorkerMessage) => void
}

const scope = self as unknown as WorkerScope

let watcher: ChatLogWatcher | null = null
let pollTimer: ReturnType<typeof setInterval> | null = null
let chosenChannels: string[] = []
let isPolling = false

function describeCause(cause: unknown): string {
  return cause instanceof Error ? `${cause.name}: ${cause.message}` : String(cause)
}

function systemLookupOf(systems: SolarSystemRef[]): SystemLookup {
  const byLowerCasedName = new Map(systems.map(system => [system.name.toLowerCase(), system]))
  return {
    find: token => {
      const system = byLowerCasedName.get(token.toLowerCase())
      return system === undefined ? null : system
    },
  }
}

function shipLookupOf(shipNames: string[]): ShipLookup {
  const known = new Set(shipNames.map(name => name.toLowerCase()))
  const maxWords = Math.max(0, ...shipNames.map(name => name.split(/\s+/).length))
  return { isShip: phrase => known.has(phrase.toLowerCase()), maxWords }
}

function stopPolling(): void {
  if (pollTimer !== null) clearInterval(pollTimer)
  pollTimer = null
  watcher = null
}

async function pollOnce(): Promise<void> {
  if (watcher === null || isPolling) return
  isPolling = true
  try {
    await watcher.poll()
  } catch (cause) {
    stopPolling()
    scope.postMessage({ type: 'state', state: 'error', cause: describeCause(cause) })
  } finally {
    isPolling = false
  }
}

function start(command: ChatLogWorkerStart): void {
  stopPolling()
  chosenChannels = command.channels
  watcher = new ChatLogWatcher({
    directory: command.folder,
    systems: systemLookupOf(command.systems),
    ships: shipLookupOf(command.ships),
    chosenChannels: () => chosenChannels,
    onChannels: channels => scope.postMessage({ type: 'channels', channels }),
    onReports: reports => scope.postMessage({ type: 'reports', reports }),
    onPreview: lines => scope.postMessage({ type: 'preview', lines }),
  })
  pollTimer = setInterval(() => void pollOnce(), command.intervalMs)
  scope.postMessage({ type: 'state', state: 'reading' })
  void pollOnce()
}

scope.onmessage = event => {
  const command = event.data
  if (command.type === 'start') {
    start(command)
  } else if (command.type === 'stop') {
    stopPolling()
    scope.postMessage({ type: 'state', state: 'stopped' })
  } else {
    chosenChannels = command.channels
  }
}
