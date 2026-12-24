import { ChatLogTailReader } from '@/intel/chatLogTailReader'
import { createFakeChatLogFile } from './chatLogFixtures'

const FIRST_MODIFIED = Date.UTC(2026, 11, 23, 21, 0, 0)
const SECOND_MODIFIED = Date.UTC(2026, 11, 23, 21, 1, 0)
const THIRD_MODIFIED = Date.UTC(2026, 11, 23, 21, 2, 0)

describe('chat log tail reader', () => {
  it('reads only the tail on first sight, then only the complete lines appended afterwards', async () => {
    const file = createFakeChatLogFile(
      'aldarin.intel_20261223_210000_1.txt',
      'first line here\r\nsecond line\r\nthird line\r\n',
      FIRST_MODIFIED,
    )
    const reader = new ChatLogTailReader({ initialBytes: 60 })

    expect(await reader.read('aldarin.intel', file)).toEqual(['second line', 'third line'])

    file.append('fourth line\r\nfifth li', SECOND_MODIFIED)
    expect(await reader.read('aldarin.intel', file)).toEqual(['fourth line'])

    file.append('ne\r\n', THIRD_MODIFIED)
    expect(await reader.read('aldarin.intel', file)).toEqual(['fifth line'])
  })

  it('does not read again a file whose size and last modified date are unchanged', async () => {
    const file = createFakeChatLogFile('aldarin.intel_20261223_210000_1.txt', 'first line\r\n', FIRST_MODIFIED)
    const reader = new ChatLogTailReader()

    expect(await reader.read('aldarin.intel', file)).toEqual(['first line'])
    const readsAfterFirstPass = file.slice.mock.calls.length

    expect(await reader.read('aldarin.intel', file)).toEqual([])
    expect(file.slice.mock.calls.length).toBe(readsAfterFirstPass)
  })

  it('reads a truncated file again from its beginning', async () => {
    const file = createFakeChatLogFile(
      'aldarin.intel_20261223_210000_1.txt',
      'old line one\r\nold line two\r\nold line three\r\n',
      FIRST_MODIFIED,
    )
    const reader = new ChatLogTailReader()
    await reader.read('aldarin.intel', file)

    file.replaceWith('new line\r\n', SECOND_MODIFIED)

    expect(await reader.read('aldarin.intel', file)).toEqual(['new line'])
  })
})
