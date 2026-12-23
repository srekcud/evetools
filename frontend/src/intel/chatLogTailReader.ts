export type ChatLogFileLike = {
  name: string
  size: number
  lastModified: number
  slice: (start: number, end: number) => { arrayBuffer: () => Promise<ArrayBuffer> }
}

export const DEFAULT_INITIAL_BYTES = 64 * 1024

export class ChatLogTailReader {
  constructor(private readonly options: { initialBytes?: number } = {}) {}

  async read(key: string, file: ChatLogFileLike): Promise<string[]> {
    void key
    void file
    void this.options
    return []
  }
}
