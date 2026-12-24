import { channelNameFromFileName, parseChatLogLine } from '@/intel/chatLogLine'
import { ChatLogTailReader, type ChatLogFileLike } from '@/intel/chatLogTailReader'
import { parseIntelText, type IntelReport, type ShipLookup, type SystemLookup } from '@/intel/intelReportParser'

export type ChatLogEntryLike = { kind: 'file' | 'directory'; name: string; getFile: () => Promise<ChatLogFileLike> }

export type ChatLogDirectoryLike = { values: () => AsyncIterable<ChatLogEntryLike> }

export type ChatChannel = { name: string; lastModified: number; linesRead: number }

export type ReportSource = 'local' | 'relay'

export type ChannelReport = IntelReport & { channel: string; reporter: string; at: number; source?: ReportSource }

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

export const DEFAULT_POLL_INTERVAL_MS = 2000
export const LOCAL_CHANNEL_NAME = 'Local'
export const COLD_REPORT_MAX_AGE_MS = 10 * 60 * 1000

const CHAT_LOG_FILE_EXTENSION = '.txt'
const SYSTEM_SPEAKER_NAME = 'eve system'

type LatestFile = { name: string; getFile: () => Promise<ChatLogFileLike> }

export class ChatLogWatcher {
  private readonly reader: ChatLogTailReader
  private readonly linesReadByChannel = new Map<string, number>()
  private readonly filesAlreadyRead = new Set<string>()

  constructor(private readonly options: ChatLogWatcherOptions) {
    this.reader = new ChatLogTailReader(options.initialBytes === undefined ? {} : { initialBytes: options.initialBytes })
  }

  async poll(): Promise<void> {
    const latestByChannel = await this.latestFileByChannel()
    const chosen = new Set(this.options.chosenChannels())
    const channels: ChatChannel[] = []
    const reports: ChannelReport[] = []
    const previews: PreviewLine[] = []

    for (const [channel, latest] of latestByChannel) {
      const file = await latest.getFile()
      if (chosen.has(channel)) {
        const isColdStart = !this.filesAlreadyRead.has(file.name)
        this.filesAlreadyRead.add(file.name)
        const lines = await this.reader.read(file.name, file)
        this.collect(channel, lines, isColdStart, reports, previews)
      }
      channels.push({ name: channel, lastModified: file.lastModified, linesRead: this.linesReadOf(channel) })
    }

    this.options.onChannels(channels)
    if (reports.length > 0) this.options.onReports(reports)
    if (previews.length > 0) this.options.onPreview(previews)
  }

  private async latestFileByChannel(): Promise<Map<string, LatestFile>> {
    const latestByChannel = new Map<string, LatestFile>()
    for await (const entry of this.options.directory.values()) {
      if (entry.kind !== 'file' || !entry.name.endsWith(CHAT_LOG_FILE_EXTENSION)) continue
      const channel = channelNameFromFileName(entry.name)
      if (channel === null || channel === LOCAL_CHANNEL_NAME) continue
      const known = latestByChannel.get(channel)
      if (known === undefined || entry.name > known.name) latestByChannel.set(channel, entry)
    }
    return latestByChannel
  }

  private linesReadOf(channel: string): number {
    const linesRead = this.linesReadByChannel.get(channel)
    return linesRead === undefined ? 0 : linesRead
  }

  private collect(
    channel: string,
    lines: string[],
    isColdStart: boolean,
    reports: ChannelReport[],
    previews: PreviewLine[],
  ): void {
    const oldestColdReportAt = Date.now() - COLD_REPORT_MAX_AGE_MS
    let linesRead = this.linesReadOf(channel)
    for (const rawLine of lines) {
      const line = parseChatLogLine(rawLine)
      if (line === null || line.speaker === '' || line.speaker.toLowerCase() === SYSTEM_SPEAKER_NAME) continue
      linesRead++
      const isTooOld = isColdStart && line.at < oldestColdReportAt
      const report = isTooOld ? null : parseIntelText(line.text, this.options.systems, this.options.ships)
      previews.push({ channel, at: line.at, text: line.text, report })
      if (report !== null) reports.push({ ...report, channel, reporter: line.speaker, at: line.at })
    }
    this.linesReadByChannel.set(channel, linesRead)
  }
}
