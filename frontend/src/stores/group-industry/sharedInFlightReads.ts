export function createSharedInFlightReads(): (key: string, startRead: () => Promise<void>) => Promise<void> {
  const readsInFlight = new Map<string, Promise<void>>()
  return (key, startRead) => {
    const readInFlight = readsInFlight.get(key)
    if (readInFlight !== undefined) return readInFlight
    const read = startRead().finally(() => readsInFlight.delete(key))
    readsInFlight.set(key, read)
    return read
  }
}
