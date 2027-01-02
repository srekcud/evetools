import { companionSources, type CompanionSourcesInput } from '@/intel/companionSources'

function inputOf(overrides: Partial<CompanionSourcesInput> = {}): CompanionSourcesInput {
  return {
    readerState: 'reading',
    channelCount: 2,
    relaySettings: { share: false, receive: true },
    shareState: 'idle',
    loadError: null,
    ...overrides,
  }
}

describe('companion sources', () => {
  it('reports the chosen channels and the received relay as healthy while reading', () => {
    expect(companionSources(inputOf())).toStrictEqual({
      reading: 'channels',
      channelCount: 2,
      relay: 'receive',
      relayProblem: null,
      hasProblem: false,
    })
  })

  it('flags a reader that reads with no channel chosen', () => {
    const sources = companionSources(inputOf({ channelCount: 0 }))

    expect(sources.reading).toBe('noChannel')
    expect(sources.hasProblem).toBe(true)
  })

  it.each([
    ['unsupported', 'unsupported'],
    ['needs-permission', 'permission'],
    ['error', 'error'],
    ['stopped', 'stopped'],
  ] as const)('flags a reader in the %s state', (readerState, reading) => {
    const sources = companionSources(inputOf({ readerState }))

    expect(sources.reading).toBe(reading)
    expect(sources.hasProblem).toBe(true)
  })

  it('does not flag a missing folder while the relay is received', () => {
    const sources = companionSources(inputOf({ readerState: 'idle' }))

    expect(sources.reading).toBe('none')
    expect(sources.hasProblem).toBe(false)
  })

  it('flags a missing folder when the relay is not received either', () => {
    const sources = companionSources(inputOf({ readerState: 'idle', relaySettings: { share: true, receive: false } }))

    expect(sources.hasProblem).toBe(true)
  })

  it.each([
    [{ share: true, receive: true }, 'both'],
    [{ share: false, receive: true }, 'receive'],
    [{ share: true, receive: false }, 'share'],
    [{ share: false, receive: false }, 'off'],
  ] as const)('names the relay state for %j', (relaySettings, relay) => {
    const sources = companionSources(inputOf({ relaySettings }))

    expect(sources.relay).toBe(relay)
    expect(sources.hasProblem).toBe(false)
  })

  it('flags a relay that cannot be loaded while it is received', () => {
    const sources = companionSources(inputOf({ loadError: 'timeout' }))

    expect(sources.relayProblem).toBe('load')
    expect(sources.hasProblem).toBe(true)
  })

  it('ignores a load error when the relay is not received', () => {
    const sources = companionSources(inputOf({ relaySettings: { share: false, receive: false }, loadError: 'timeout' }))

    expect(sources.relayProblem).toBeNull()
    expect(sources.hasProblem).toBe(false)
  })

  it('flags a relay send that failed while the relay is shared', () => {
    const sources = companionSources(inputOf({ relaySettings: { share: true, receive: false }, shareState: 'error' }))

    expect(sources.relayProblem).toBe('send')
    expect(sources.hasProblem).toBe(true)
  })

  it('ignores a send error when the relay is not shared', () => {
    expect(companionSources(inputOf({ shareState: 'error' })).relayProblem).toBeNull()
  })

  it('keeps the load problem ahead of the send problem', () => {
    const sources = companionSources(inputOf({ relaySettings: { share: true, receive: true }, shareState: 'error', loadError: 'timeout' }))

    expect(sources.relayProblem).toBe('load')
  })
})
