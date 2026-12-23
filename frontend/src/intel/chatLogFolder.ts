import type { ChatLogDirectoryLike } from '@/intel/chatLogWatcher'

export type ChatLogPermission = 'granted' | 'prompt' | 'denied'

export type ChatLogFolderHandle = {
  queryPermission: (descriptor: { mode: 'read' }) => Promise<ChatLogPermission>
  requestPermission: (descriptor: { mode: 'read' }) => Promise<ChatLogPermission>
}

export type ChatLogDirectoryHandle = ChatLogFolderHandle & ChatLogDirectoryLike & { name: string }

export type LoadedChatLogFolder = { handle: ChatLogDirectoryHandle; permission: ChatLogPermission }

type DirectoryPickerScope = {
  showDirectoryPicker: (options: { id: string; mode: 'read' }) => Promise<ChatLogDirectoryHandle>
}

const DIRECTORY_PICKER_ID = 'evetools-chatlogs'
const READ_ONLY_DESCRIPTOR = { mode: 'read' } as const
const DATABASE_NAME = 'evetools-intel'
const DATABASE_VERSION = 1
const HANDLES_STORE_NAME = 'handles'
const CHAT_LOG_HANDLE_KEY = 'chatlogs'

export function isChatLogReadingSupported(scope: object = window): boolean {
  return 'showDirectoryPicker' in scope
}

export async function chatLogPermissionOf(handle: ChatLogFolderHandle): Promise<ChatLogPermission> {
  try {
    return await handle.queryPermission(READ_ONLY_DESCRIPTOR)
  } catch {
    return 'denied'
  }
}

function settled<Result>(request: IDBRequest<Result>): Promise<Result> {
  return new Promise((resolve, reject) => {
    request.onsuccess = () => resolve(request.result)
    request.onerror = () => reject(request.error)
  })
}

function openHandlesDatabase(): Promise<IDBDatabase> {
  const request = indexedDB.open(DATABASE_NAME, DATABASE_VERSION)
  request.onupgradeneeded = () => {
    request.result.createObjectStore(HANDLES_STORE_NAME)
  }
  return settled(request)
}

async function saveChatLogHandle(handle: ChatLogDirectoryHandle): Promise<void> {
  const database = await openHandlesDatabase()
  try {
    const store = database.transaction(HANDLES_STORE_NAME, 'readwrite').objectStore(HANDLES_STORE_NAME)
    await settled(store.put(handle, CHAT_LOG_HANDLE_KEY))
  } finally {
    database.close()
  }
}

async function readChatLogHandle(): Promise<ChatLogDirectoryHandle | null> {
  const database = await openHandlesDatabase()
  try {
    const store = database.transaction(HANDLES_STORE_NAME, 'readonly').objectStore(HANDLES_STORE_NAME)
    const stored: ChatLogDirectoryHandle | undefined = await settled(store.get(CHAT_LOG_HANDLE_KEY))
    return stored === undefined ? null : stored
  } finally {
    database.close()
  }
}

export async function pickChatLogFolder(): Promise<ChatLogDirectoryHandle> {
  const scope = window as unknown as Partial<DirectoryPickerScope>
  if (scope.showDirectoryPicker === undefined) throw new Error('showDirectoryPicker is not available in this browser')
  const handle = await scope.showDirectoryPicker({ id: DIRECTORY_PICKER_ID, mode: 'read' })
  await saveChatLogHandle(handle)
  return handle
}

export async function loadChatLogFolder(): Promise<LoadedChatLogFolder | null> {
  const handle = await readChatLogHandle()
  if (handle === null) return null
  return { handle, permission: await chatLogPermissionOf(handle) }
}

export function requestChatLogPermission(handle: ChatLogFolderHandle): Promise<ChatLogPermission> {
  return handle.requestPermission(READ_ONLY_DESCRIPTOR)
}
