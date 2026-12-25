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

  it('runs a single tail read after the read in flight for a fresh call and gives it the tail result', async () => {
    const sharedRead = createSharedInFlightReads()
    const inFlight = deferredRead()
    const tail = deferredRead()
    const startInFlightRead = vi.fn(() => inFlight.promise)
    const startTailRead = vi.fn(() => tail.promise)
    let freshSettled = false

    sharedRead('project-42', startInFlightRead)
    const fresh = sharedRead('project-42', startTailRead, { fresh: true }).then(() => {
      freshSettled = true
    })
    expect(startTailRead).not.toHaveBeenCalled()

    inFlight.resolve()
    await new Promise((resolve) => setTimeout(resolve, 0))
    expect(startTailRead).toHaveBeenCalledTimes(1)
    expect(freshSettled).toBe(false)

    tail.resolve()
    await fresh

    expect(startInFlightRead).toHaveBeenCalledTimes(1)
    expect(startTailRead).toHaveBeenCalledTimes(1)
    expect(freshSettled).toBe(true)
  })

  it('shares one tail read between two fresh calls made during the same read in flight', async () => {
    const sharedRead = createSharedInFlightReads()
    const inFlight = deferredRead()
    const startInFlightRead = vi.fn(() => inFlight.promise)
    const startFirstTailRead = vi.fn(() => Promise.resolve())
    const startSecondTailRead = vi.fn(() => Promise.resolve())

    sharedRead('project-42', startInFlightRead)
    const firstFresh = sharedRead('project-42', startFirstTailRead, { fresh: true })
    const secondFresh = sharedRead('project-42', startSecondTailRead, { fresh: true })
    inFlight.resolve()
    await Promise.all([firstFresh, secondFresh])

    expect(startInFlightRead).toHaveBeenCalledTimes(1)
    expect(startFirstTailRead).toHaveBeenCalledTimes(1)
    expect(startSecondTailRead).not.toHaveBeenCalled()
    expect(secondFresh).toBe(firstFresh)
  })

  it('runs a single read for a fresh call made while no read is in flight', async () => {
    const sharedRead = createSharedInFlightReads()
    const startRead = vi.fn(() => Promise.resolve())

    await sharedRead('project-42', startRead, { fresh: true })

    expect(startRead).toHaveBeenCalledTimes(1)
  })
})
