import {
  chatLogPermissionOf,
  isChatLogReadingSupported,
  type ChatLogFolderHandle,
  type ChatLogPermission,
} from '@/intel/chatLogFolder'

function handleWith(query: () => Promise<ChatLogPermission>): ChatLogFolderHandle {
  return { queryPermission: query, requestPermission: query }
}

describe('chat log folder', () => {
  it('supports chat log reading only when the browser offers a directory picker', () => {
    expect(isChatLogReadingSupported({})).toBe(false)
    expect(isChatLogReadingSupported({ showDirectoryPicker: () => Promise.resolve() })).toBe(true)
  })

  it('returns the permission state of the handle and never granted when the query fails', async () => {
    expect(await chatLogPermissionOf(handleWith(async () => 'prompt'))).toBe('prompt')
    expect(await chatLogPermissionOf(handleWith(async () => 'denied'))).toBe('denied')
    expect(await chatLogPermissionOf(handleWith(async () => 'granted'))).toBe('granted')
    expect(await chatLogPermissionOf(handleWith(() => Promise.reject(new Error('NotFoundError'))))).toBe('denied')
  })
})
