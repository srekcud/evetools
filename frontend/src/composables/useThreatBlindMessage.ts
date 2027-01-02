import { computed, type MaybeRefOrGetter, toValue } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ThreatBlindReason } from '@/intel/threatBlind'

export function useThreatBlindMessage(reason: MaybeRefOrGetter<ThreatBlindReason | null>, cause: MaybeRefOrGetter<string | null>) {
  const { t } = useI18n()

  return computed<string | null>(() => {
    const current = toValue(reason)
    if (current === null) return null
    if (current === 'unsupported') return t('intel.chatLogs.unsupported')
    if (current === 'permission') return t('intel.chatLogs.permissionNeeded')
    if (current === 'stopped') return t('intelCompanion.reader.stopped')
    if (current === 'error') {
      const detail = toValue(cause)
      return t('intel.chatLogs.error', { cause: detail === null ? t('intel.unknown') : detail })
    }
    return t('intelCompanion.folder.none')
  })
}
