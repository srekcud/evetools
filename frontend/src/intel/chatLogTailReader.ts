import { decodeChatLogBytes } from '@/intel/chatLogLine'

export type ChatLogFileLike = {
  name: string
  size: number
  lastModified: number
  slice: (start: number, end: number) => { arrayBuffer: () => Promise<ArrayBuffer> }
}

export const DEFAULT_INITIAL_BYTES = 64 * 1024

const BYTES_PER_UTF16_UNIT = 2
const NEWLINE_LOW_BYTE = 0x0a
const NEWLINE_HIGH_BYTE = 0x00

type ReadState = { offset: number; size: number; lastModified: number }

function isNewlineAt(bytes: Uint8Array, index: number): boolean {
  return bytes[index] === NEWLINE_LOW_BYTE && bytes[index + 1] === NEWLINE_HIGH_BYTE
}

function endOfLastCompleteLine(bytes: Uint8Array): number {
  for (let index = bytes.length - BYTES_PER_UTF16_UNIT; index >= 0; index -= BYTES_PER_UTF16_UNIT) {
    if (isNewlineAt(bytes, index)) return index + BYTES_PER_UTF16_UNIT
  }
  return 0
}

function endOfFirstLine(bytes: Uint8Array): number | null {
  for (let index = 0; index + 1 < bytes.length; index += BYTES_PER_UTF16_UNIT) {
    if (isNewlineAt(bytes, index)) return index + BYTES_PER_UTF16_UNIT
  }
  return null
}

function linesOf(bytes: Uint8Array): string[] {
  const decoded = decodeChatLogBytes(bytes.buffer.slice(bytes.byteOffset, bytes.byteOffset + bytes.byteLength) as ArrayBuffer)
  const lines = decoded.split('\n')
  lines.pop()
  return lines
}

export class ChatLogTailReader {
  private readonly states = new Map<string, ReadState>()
  private readonly initialBytes: number

  constructor(options: { initialBytes?: number } = {}) {
    this.initialBytes = options.initialBytes ?? DEFAULT_INITIAL_BYTES
  }

  async read(key: string, file: ChatLogFileLike): Promise<string[]> {
    const state = this.states.get(key)
    const { size, lastModified } = file
    if (state !== undefined && state.size === size && state.lastModified === lastModified) return []

    const isColdStart = state === undefined || size < state.size
    const start = isColdStart ? this.coldStartOffset(size) : state.offset
    if (start >= size) {
      this.states.set(key, { offset: start, size, lastModified })
      return []
    }

    const buffer = await file.slice(start, size).arrayBuffer()
    const bytes = new Uint8Array(buffer, 0, buffer.byteLength - (buffer.byteLength % BYTES_PER_UTF16_UNIT))
    const completeEnd = endOfLastCompleteLine(bytes)
    const firstLineEnd = isColdStart && start > 0 ? endOfFirstLine(bytes) : 0
    const completeStart = firstLineEnd ?? completeEnd

    this.states.set(key, { offset: start + completeEnd, size, lastModified })
    return linesOf(bytes.subarray(completeStart, completeEnd))
  }

  private coldStartOffset(size: number): number {
    const start = Math.max(0, size - this.initialBytes)
    return start % BYTES_PER_UTF16_UNIT === 0 ? start : start + 1
  }
}
