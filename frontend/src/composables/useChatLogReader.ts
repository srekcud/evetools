import { storeToRefs } from 'pinia'
import { onScopeDispose, ref } from 'vue'
import {
  chatLogPermissionOf,
  isChatLogReadingSupported,
  loadChatLogFolder,
  pickChatLogFolder,
  requestChatLogPermission,
  type ChatLogDirectoryHandle,
  type ChatLogPermission,
} from '@/intel/chatLogFolder'
import { DEFAULT_POLL_INTERVAL_MS, type ChatChannel, type PreviewLine } from '@/intel/chatLogWatcher'
import type { ChatLogWorkerCommand, ChatLogWorkerMessage } from '@/intel/chatLogWorkerProtocol'
import type { SolarSystemRef } from '@/intel/intelReportParser'
import { useIntelReportsStore } from '@/stores/intelReports'

export type ChatLogReaderState = 'unsupported' | 'idle' | 'needs-permission' | 'reading' | 'stopped' | 'error'

export const CHOSEN_CHANNELS_STORAGE_KEY = 'intel.chatLogs.channels'
export const PREVIEW_LINE_LIMIT = 10

const PICKER_CANCELLED_ERROR_NAME = 'AbortError'
const PERMISSION_DENIED_CAUSE = 'NotAllowedError: read permission on the chat logs folder was denied'

function describeCause(cause: unknown): string {
  return cause instanceof Error ? `${cause.name}: ${cause.message}` : String(cause)
}

function readChosenChannels(): string[] {
  try {
    const stored = localStorage.getItem(CHOSEN_CHANNELS_STORAGE_KEY)
    if (stored === null) return []
    const parsed: unknown = JSON.parse(stored)
    return Array.isArray(parsed) && parsed.every(name => typeof name === 'string') ? parsed : []
  } catch {
    return []
  }
}

function writeChosenChannels(channels: string[]): void {
  try {
    localStorage.setItem(CHOSEN_CHANNELS_STORAGE_KEY, JSON.stringify(channels))
  } catch {
    return
  }
}

export function useChatLogReader(systems: () => SolarSystemRef[], ships: () => string[] = () => []) {
  const supported = isChatLogReadingSupported()
  const reportsStore = useIntelReportsStore()
  const { reports } = storeToRefs(reportsStore)
  const state = ref<ChatLogReaderState>(supported ? 'idle' : 'unsupported')
  const errorCause = ref<string | null>(null)
  const channels = ref<ChatChannel[]>([])
  const preview = ref<PreviewLine[]>([])
  const folderName = ref<string | null>(null)
  const chosenChannels = ref<string[]>(readChosenChannels())
  let worker: Worker | null = null
  let folder: ChatLogDirectoryHandle | null = null

  function fail(cause: string): void {
    state.value = 'error'
    errorCause.value = cause
  }

  function handleWorkerMessage(message: ChatLogWorkerMessage): void {
    if (message.type === 'channels') {
      channels.value = message.channels
    } else if (message.type === 'reports') {
      reportsStore.addReports(message.reports)
    } else if (message.type === 'preview') {
      preview.value = [...preview.value, ...message.lines].slice(-PREVIEW_LINE_LIMIT)
    } else if (message.state === 'error') {
      fail(message.cause)
    } else {
      state.value = message.state
      errorCause.value = null
    }
  }

  function ensureWorker(): Worker {
    if (worker !== null) return worker
    const created = new Worker(new URL('@/intel/chatLogWorker.ts', import.meta.url), { type: 'module' })
    created.onmessage = (event: MessageEvent<ChatLogWorkerMessage>) => handleWorkerMessage(event.data)
    created.onerror = event => fail(event.message)
    worker = created
    return created
  }

  function send(command: ChatLogWorkerCommand): void {
    ensureWorker().postMessage(command)
  }

  function startReading(handle: ChatLogDirectoryHandle): void {
    folder = handle
    send({
      type: 'start',
      folder: handle,
      channels: [...chosenChannels.value],
      systems: systems().map(({ id, name }) => ({ id, name })),
      ships: [...ships()],
      intervalMs: DEFAULT_POLL_INTERVAL_MS,
    })
  }

  function applyPermission(handle: ChatLogDirectoryHandle, permission: ChatLogPermission): void {
    folder = handle
    folderName.value = handle.name
    if (permission === 'granted') {
      startReading(handle)
    } else if (permission === 'prompt') {
      state.value = 'needs-permission'
    } else {
      fail(PERMISSION_DENIED_CAUSE)
    }
  }

  async function restoreFolder(): Promise<void> {
    if (!supported) return
    try {
      const loaded = await loadChatLogFolder()
      if (loaded !== null) applyPermission(loaded.handle, loaded.permission)
    } catch (cause) {
      fail(describeCause(cause))
    }
  }

  async function chooseFolder(): Promise<void> {
    if (!supported) return
    try {
      const handle = await pickChatLogFolder()
      applyPermission(handle, await chatLogPermissionOf(handle))
    } catch (cause) {
      if (cause instanceof DOMException && cause.name === PICKER_CANCELLED_ERROR_NAME) return
      fail(describeCause(cause))
    }
  }

  async function resume(): Promise<void> {
    if (!supported || folder === null) return
    try {
      applyPermission(folder, await requestChatLogPermission(folder))
    } catch (cause) {
      fail(describeCause(cause))
    }
  }

  function stop(): void {
    if (worker !== null) send({ type: 'stop' })
  }

  function setChannelChosen(name: string, chosen: boolean): void {
    const remaining = chosenChannels.value.filter(channel => channel !== name)
    chosenChannels.value = chosen ? [...remaining, name] : remaining
    writeChosenChannels(chosenChannels.value)
    if (worker !== null) send({ type: 'setChannels', channels: [...chosenChannels.value] })
  }

  onScopeDispose(() => worker?.terminate())

  return { supported, state, errorCause, folderName, channels, chosenChannels, preview, reports, restoreFolder, chooseFolder, resume, stop, setChannelChosen }
}
