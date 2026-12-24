export type ChatLogLine = { at: number; speaker: string; text: string }

const MESSAGE_LINE_PATTERN = /^\[ (\d{4})\.(\d{2})\.(\d{2}) (\d{2}):(\d{2}):(\d{2}) \] (.*?)> (.*)$/
const HEADER_CHANNEL_PATTERN = /^\s*Channel Name:\s+(.+?)\s*$/
const FILE_NAME_CHANNEL_PATTERN = /^(.+)_\d{8}_\d{6}(?:_\d+)?\.txt$/
const CHAT_LOG_ENCODING = 'utf-16le'

export function decodeChatLogBytes(bytes: ArrayBuffer): string {
  return new TextDecoder(CHAT_LOG_ENCODING).decode(bytes).replace(/\r\n/g, '\n')
}

export function parseChatLogLine(raw: string): ChatLogLine | null {
  const match = MESSAGE_LINE_PATTERN.exec(raw)
  if (match === null) return null
  const [, year, month, day, hours, minutes, seconds, speaker, text] = match
  return {
    at: Date.UTC(Number(year), Number(month) - 1, Number(day), Number(hours), Number(minutes), Number(seconds)),
    speaker: speaker.trim(),
    text: text.trim(),
  }
}

export function parseChatLogHeader(lines: string[]): string | null {
  for (const line of lines) {
    const match = HEADER_CHANNEL_PATTERN.exec(line)
    if (match !== null) return match[1]
  }
  return null
}

export function channelNameFromFileName(fileName: string): string | null {
  const match = FILE_NAME_CHANNEL_PATTERN.exec(fileName)
  return match === null ? null : match[1]
}
