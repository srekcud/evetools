export type SharedReadOptions = { fresh?: boolean }

export type SharedInFlightReads = (key: string, startRead: () => Promise<void>, options?: SharedReadOptions) => Promise<void>

export function createSharedInFlightReads(): SharedInFlightReads {
  const readsInFlight = new Map<string, Promise<void>>()
  const tailReads = new Map<string, Promise<void>>()

  function launch(key: string, startRead: () => Promise<void>): Promise<void> {
    const read = startRead().finally(() => readsInFlight.delete(key))
    readsInFlight.set(key, read)
    return read
  }

  return (key, startRead, options = {}) => {
    const readInFlight = readsInFlight.get(key)
    if (readInFlight === undefined) return launch(key, startRead)
    if (options.fresh !== true) return readInFlight
    const queuedTail = tailReads.get(key)
    if (queuedTail !== undefined) return queuedTail
    const runTail = (): Promise<void> => {
      tailReads.delete(key)
      return launch(key, startRead)
    }
    const tail = readInFlight.then(runTail, runTail)
    tailReads.set(key, tail)
    return tail
  }
}
