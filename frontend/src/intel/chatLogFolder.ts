export type ChatLogPermission = 'granted' | 'prompt' | 'denied'

export type ChatLogFolderHandle = {
  queryPermission: (descriptor: { mode: 'read' }) => Promise<ChatLogPermission>
  requestPermission: (descriptor: { mode: 'read' }) => Promise<ChatLogPermission>
}

export function isChatLogReadingSupported(scope: object = window): boolean {
  void scope
  return true
}

export async function chatLogPermissionOf(handle: ChatLogFolderHandle): Promise<ChatLogPermission> {
  void handle
  return 'granted'
}
