export type ChatLogLine = { at: number; speaker: string; text: string }

export function decodeChatLogBytes(bytes: ArrayBuffer): string {
  void bytes
  return ''
}

export function parseChatLogLine(raw: string): ChatLogLine | null {
  void raw
  return null
}

export function parseChatLogHeader(lines: string[]): string | null {
  void lines
  return null
}

export function channelNameFromFileName(fileName: string): string | null {
  void fileName
  return null
}
