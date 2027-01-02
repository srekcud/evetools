import type { ChatLogReaderState } from '@/composables/useChatLogReader'
import { isExpired } from '@/intel/relay'
import type { StoredReport } from '@/stores/intelReports'

export type ThreatBlindReason = 'unsupported' | 'none' | 'permission' | 'error' | 'stopped'

const BLIND_REASON_BY_READER_STATE: Record<Exclude<ChatLogReaderState, 'reading'>, ThreatBlindReason> = {
  unsupported: 'unsupported',
  idle: 'none',
  'needs-permission': 'permission',
  error: 'error',
  stopped: 'stopped',
}

export function threatBlindReason(readerState: ChatLogReaderState, reports: readonly StoredReport[], nowMs: number): ThreatBlindReason | null {
  if (readerState === 'reading') return null
  if (reports.some(report => report.source === 'relay' && !isExpired(report, nowMs))) return null
  return BLIND_REASON_BY_READER_STATE[readerState]
}
