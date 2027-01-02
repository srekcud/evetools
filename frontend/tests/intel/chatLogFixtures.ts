import type { ChatLogFileLike } from '@/intel/chatLogTailReader'
import type { ChatLogDirectoryLike, ChatLogEntryLike } from '@/intel/chatLogWatcher'
import type { ShipLookup, SolarSystemRef, SystemLookup } from '@/intel/intelReportParser'

const BYTE_ORDER_MARK = '﻿'

export function utf16leBytes(text: string, withBom = true): Uint8Array {
  const content = withBom ? BYTE_ORDER_MARK + text : text
  const bytes = new Uint8Array(content.length * 2)
  const view = new DataView(bytes.buffer)
  for (let index = 0; index < content.length; index++) {
    view.setUint16(index * 2, content.charCodeAt(index), true)
  }
  return bytes
}

export type FakeChatLogFile = ChatLogFileLike & {
  slice: ReturnType<typeof vi.fn<ChatLogFileLike['slice']>>
  replaceWith: (text: string, lastModified: number) => void
  append: (text: string, lastModified: number) => void
}

export function createFakeChatLogFile(name: string, text: string, lastModified: number): FakeChatLogFile {
  let bytes = utf16leBytes(text)
  const file = {
    name,
    lastModified,
    get size() {
      return bytes.length
    },
    slice: vi.fn((start: number, end: number) => ({
      arrayBuffer: async () => bytes.slice(start, end).buffer as ArrayBuffer,
    })),
    replaceWith(next: string, modifiedAt: number) {
      bytes = utf16leBytes(next)
      file.lastModified = modifiedAt
    },
    append(extra: string, modifiedAt: number) {
      const addition = utf16leBytes(extra, false)
      const merged = new Uint8Array(bytes.length + addition.length)
      merged.set(bytes, 0)
      merged.set(addition, bytes.length)
      bytes = merged
      file.lastModified = modifiedAt
    },
  }
  return file as unknown as FakeChatLogFile
}

export function createFakeDirectory(files: FakeChatLogFile[], subDirectoryNames: string[] = []): ChatLogDirectoryLike {
  const entries: ChatLogEntryLike[] = [
    ...subDirectoryNames.map(name => ({
      kind: 'directory' as const,
      name,
      getFile: async (): Promise<ChatLogFileLike> => {
        throw new Error('not a file')
      },
    })),
    ...files.map(file => ({ kind: 'file' as const, name: file.name, getFile: async () => file })),
  ]
  return {
    values: () =>
      (async function* () {
        for (const entry of entries) yield entry
      })(),
  }
}

export function createSystemLookup(systems: SolarSystemRef[]): SystemLookup {
  const byLowerName = new Map(systems.map(system => [system.name.toLowerCase(), system]))
  return { find: token => byLowerName.get(token.toLowerCase()) ?? null }
}

export function createShipLookup(shipNames: string[]): ShipLookup {
  const known = new Set(shipNames.map(name => name.toLowerCase()))
  const maxWords = Math.max(0, ...shipNames.map(name => name.split(/\s+/).length))
  return { isShip: phrase => known.has(phrase.toLowerCase()), maxWords }
}

export const K7_MDS: SolarSystemRef = { id: 30001, name: 'K7-MDS' }
export const ZERO_P_F3K: SolarSystemRef = { id: 30002, name: '0P-F3K' }
export const MJ_5F9: SolarSystemRef = { id: 30003, name: 'MJ-5F9' }

export const TEST_SYSTEMS = createSystemLookup([K7_MDS, ZERO_P_F3K, MJ_5F9])
export const TEST_SHIPS = createShipLookup(['sabre', 'loki'])
