import type { ChatLogReaderState } from '@/composables/useChatLogReader'
import type { RelaySettings } from '@/intel/relaySettings'
import type { RelayShareState } from '@/stores/intelRelay'

export type SourcesReading = 'channels' | 'noChannel' | 'unsupported' | 'none' | 'permission' | 'error' | 'stopped'
export type SourcesRelay = 'both' | 'receive' | 'share' | 'off'
export type SourcesRelayProblem = 'load' | 'send'

export type CompanionSourcesInput = {
  readerState: ChatLogReaderState
  channelCount: number
  relaySettings: RelaySettings
  shareState: RelayShareState
  loadError: string | null
}

export type CompanionSources = {
  reading: SourcesReading
  channelCount: number
  relay: SourcesRelay
  relayProblem: SourcesRelayProblem | null
  hasProblem: boolean
}

const READING_BY_READER_STATE: Record<Exclude<ChatLogReaderState, 'reading'>, SourcesReading> = {
  unsupported: 'unsupported',
  idle: 'none',
  'needs-permission': 'permission',
  error: 'error',
  stopped: 'stopped',
}

function readingOf(readerState: ChatLogReaderState, channelCount: number): SourcesReading {
  if (readerState !== 'reading') return READING_BY_READER_STATE[readerState]
  return channelCount > 0 ? 'channels' : 'noChannel'
}

function relayOf(settings: RelaySettings): SourcesRelay {
  if (settings.receive && settings.share) return 'both'
  if (settings.receive) return 'receive'
  return settings.share ? 'share' : 'off'
}

function relayProblemOf(input: CompanionSourcesInput): SourcesRelayProblem | null {
  if (input.relaySettings.receive && input.loadError !== null) return 'load'
  if (input.relaySettings.share && input.shareState === 'error') return 'send'
  return null
}

export function companionSources(input: CompanionSourcesInput): CompanionSources {
  const reading = readingOf(input.readerState, input.channelCount)
  const relayProblem = relayProblemOf(input)
  const coveredByRelay = reading === 'none' && input.relaySettings.receive
  const readingIsWrong = reading !== 'channels' && !coveredByRelay
  return {
    reading,
    channelCount: input.channelCount,
    relay: relayOf(input.relaySettings),
    relayProblem,
    hasProblem: readingIsWrong || relayProblem !== null,
  }
}
