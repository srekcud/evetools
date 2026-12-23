import type { ChatLogFileLike } from '@/intel/chatLogTailReader'
import type { IntelReport, ShipLookup, SystemLookup } from '@/intel/intelReportParser'

export type ChatLogEntryLike = { kind: 'file' | 'directory'; name: string; getFile: () => Promise<ChatLogFileLike> }

export type ChatLogDirectoryLike = { values: () => AsyncIterable<ChatLogEntryLike> }

export type ChatChannel = { name: string; lastModified: number; linesRead: number }

export type ChannelReport = IntelReport & { channel: string; reporter: string; at: number }

export type PreviewLine = { channel: string; at: number; text: string; report: IntelReport | null }

export type ChatLogWatcherOptions = {
  directory: ChatLogDirectoryLike
  systems: SystemLookup
  ships?: ShipLookup
  initialBytes?: number
  chosenChannels: () => string[]
  onChannels: (channels: ChatChannel[]) => void
  onReports: (reports: ChannelReport[]) => void
  onPreview: (lines: PreviewLine[]) => void
}

export class ChatLogWatcher {
  constructor(private readonly options: ChatLogWatcherOptions) {}

  async poll(): Promise<void> {
    void this.options
  }
}
