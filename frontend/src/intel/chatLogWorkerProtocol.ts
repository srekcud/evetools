import type { ChatLogDirectoryHandle } from '@/intel/chatLogFolder'
import type { ChannelReport, ChatChannel, PreviewLine } from '@/intel/chatLogWatcher'
import type { SolarSystemRef } from '@/intel/intelReportParser'

export type ChatLogWorkerStart = {
  type: 'start'
  folder: ChatLogDirectoryHandle
  channels: string[]
  systems: SolarSystemRef[]
  ships: string[]
  intervalMs: number
}

export type ChatLogWorkerCommand =
  | ChatLogWorkerStart
  | { type: 'stop' }
  | { type: 'setChannels'; channels: string[] }

export type ChatLogWorkerMessage =
  | { type: 'channels'; channels: ChatChannel[] }
  | { type: 'reports'; reports: ChannelReport[] }
  | { type: 'preview'; lines: PreviewLine[] }
  | { type: 'state'; state: 'reading' | 'stopped' }
  | { type: 'state'; state: 'error'; cause: string }
