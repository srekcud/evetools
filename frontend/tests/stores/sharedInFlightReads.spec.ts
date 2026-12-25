import { createSharedInFlightReads } from '@/stores/group-industry/sharedInFlightReads'

function deferredRead() {
  let resolve!: () => void
  let reject!: (reason: Error) => void
  const promise = new Promise<void>((resolvePromise, rejectPromise) => {
    resolve = resolvePromise
    reject = rejectPromise
  })
  return { promise, resolve, reject }
}

describe('createSharedInFlightReads', () => {
  it('runs the read once for two simultaneous calls on the same key and gives both the same promise', async () => {
    const sharedRead = createSharedInFlightReads()
    const deferred = deferredRead()
    const startRead = vi.fn(() => deferred.promise)

    const first = sharedRead('project-42', startRead)
    const second = sharedRead('project-42', startRead)
    deferred.resolve()
    await Promise.all([first, second])

    expect(startRead).toHaveBeenCalledTimes(1)
    expect(second).toBe(first)
  })

  it('runs one read per key when simultaneous calls use different keys', async () => {
    const sharedRead = createSharedInFlightReads()
    const deferredProject = deferredRead()
    const deferredInvention = deferredRead()
    const startProjectRead = vi.fn(() => deferredProject.promise)
    const startInventionRead = vi.fn(() => deferredInvention.promise)

    const project = sharedRead('project-42', startProjectRead)
    const invention = sharedRead('invention-42', startInventionRead)
    deferredProject.resolve()
    deferredInvention.resolve()
    await Promise.all([project, invention])

    expect(startProjectRead).toHaveBeenCalledTimes(1)
    expect(startInventionRead).toHaveBeenCalledTimes(1)
  })

  it('runs a new read for a call made after the previous read resolved', async () => {
    const sharedRead = createSharedInFlightReads()
    const startRead = vi.fn(() => Promise.resolve())

    await sharedRead('project-42', startRead)
    await sharedRead('project-42', startRead)

    expect(startRead).toHaveBeenCalledTimes(2)
  })

  it('rejects both simultaneous callers with the same error then runs a new read on the next call', async () => {
    const sharedRead = createSharedInFlightReads()
    const deferred = deferredRead()
    const failure = new Error('ESI unavailable')
    const startFailingRead = vi.fn(() => deferred.promise)

    const first = sharedRead('project-42', startFailingRead)
    const second = sharedRead('project-42', startFailingRead)
    const firstOutcome = expect(first).rejects.toBe(failure)
    const secondOutcome = expect(second).rejects.toBe(failure)
    deferred.reject(failure)
    await Promise.all([firstOutcome, secondOutcome])

    const startRetryRead = vi.fn(() => Promise.resolve())
    await sharedRead('project-42', startRetryRead)

    expect(startFailingRead).toHaveBeenCalledTimes(1)
    expect(startRetryRead).toHaveBeenCalledTimes(1)
  })
})
