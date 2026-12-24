import { effectScope } from 'vue'
import { useChatLogReader } from '@/composables/useChatLogReader'
import { useIntelAlerts } from '@/composables/useIntelAlerts'
import { useIntelRelay } from '@/composables/useIntelRelay'
import { useIntelMapStore } from '@/stores/intelMap'
import { useIntelRelayStore } from '@/stores/intelRelay'

type SharedIntelReader = {
  reader: ReturnType<typeof useChatLogReader>
  ensureStarted: () => Promise<void>
  chooseFolder: () => Promise<void>
  resume: () => Promise<void>
}

let shared: SharedIntelReader | null = null

function createSharedReader(): SharedIntelReader {
  const scope = effectScope(true)
  const intelStore = useIntelMapStore()
  const relayStore = useIntelRelayStore()
  const created = scope.run(() => {
    useIntelAlerts()
    useIntelRelay()
    return useChatLogReader(() => intelStore.solarSystems, () => intelStore.ships)
  })
  if (created === undefined) throw new Error('The intel reader scope did not start')
  const reader: ReturnType<typeof useChatLogReader> = created

  let startPromise: Promise<void> | null = null

  async function start(): Promise<void> {
    void relayStore.loadRecent()
    await intelStore.ensureOwnCharacters()
    if (!reader.supported) return
    if (!(await intelStore.loadSolarSystems())) {
      startPromise = null
      return
    }
    await reader.restoreFolder()
  }

  function ensureStarted(): Promise<void> {
    if (startPromise === null) startPromise = start()
    return startPromise
  }

  async function chooseFolder(): Promise<void> {
    if (await intelStore.loadSolarSystems()) await reader.chooseFolder()
  }

  async function resume(): Promise<void> {
    if (await intelStore.loadSolarSystems()) await reader.resume()
  }

  return { reader, ensureStarted, chooseFolder, resume }
}

export function useIntelReader() {
  if (shared === null) shared = createSharedReader()
  const { reader, ensureStarted, chooseFolder, resume } = shared
  return { ...reader, chooseFolder, resume, ensureStarted }
}
